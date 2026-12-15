<?php

declare(strict_types=1);

use App\Agents\PMCopilotAgent;
use App\Contracts\Tools\ToolInterface;
use App\Models\AgentConfiguration;
use App\Models\AIAgent;
use App\Models\GlobalAISettings;
use App\Models\User;
use App\Services\AgentBudgetService;
use App\Services\AgentPermissionService;
use App\Services\AI\NeuronGatewayTool;
use App\Services\AI\NeuronToolAdapter;
use App\Services\ToolGateway;
use App\Services\ToolRegistry;
use App\ValueObjects\AgentContext;
use NeuronAI\Chat\Messages\AssistantMessage;
use NeuronAI\Chat\Messages\ToolCallMessage;
use NeuronAI\Chat\Messages\Usage;
use NeuronAI\Chat\Messages\UserMessage;
use NeuronAI\Testing\FakeAIProvider;
use NeuronAI\Tools\ToolCall;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->team = $this->user->createTeam(['name' => 'Test Team']);

    $this->agent = AIAgent::factory()->create([
        'code' => 'neuron-integration-agent',
        'name' => 'Neuron Integration Agent',
        'description' => 'Agent for NeuronAI integration tests',
    ]);

    $this->config = AgentConfiguration::create([
        'team_id' => $this->team->id,
        'ai_agent_id' => $this->agent->id,
        'enabled' => true,
        'daily_run_limit' => 50,
        'monthly_budget_cap' => 100.00,
        'current_month_spend' => 0.00,
        'daily_spend' => 0.00,
        'can_modify_tasks' => true,
    ]);

    GlobalAISettings::create([
        'team_id' => $this->team->id,
        'total_monthly_budget' => 1000.00,
        'current_month_spend' => 0.00,
    ]);

    $this->tool = new class implements ToolInterface
    {
        /** @var array<int, array<string, mixed>> */
        public array $calls = [];

        public function name(): string
        {
            return 'task-list';
        }

        public function description(): string
        {
            return 'List tasks';
        }

        public function category(): string
        {
            return 'tasks';
        }

        public function execute(array $params): array
        {
            $this->calls[] = $params;

            return ['tasks' => ['Write spec'], 'params' => $params];
        }

        public function getParameters(): array
        {
            return [
                'status' => ['type' => 'string', 'description' => 'Task status filter', 'required' => true],
                'limit' => ['type' => 'integer', 'description' => 'Max results', 'required' => false],
            ];
        }
    };

    $this->registry = new ToolRegistry;
    $this->registry->register($this->tool);
    $this->budgetService = new AgentBudgetService;
    $this->gateway = new ToolGateway($this->registry, new AgentPermissionService, $this->budgetService);
});

test('adapter builds a NeuronAI tool that keeps the Workumi name, description and properties', function () {
    $neuronTool = NeuronToolAdapter::adapt($this->tool, $this->gateway, $this->agent, $this->config);

    expect($neuronTool)->toBeInstanceOf(NeuronGatewayTool::class)
        ->and($neuronTool->getName())->toBe('task-list')
        ->and($neuronTool->getDescription())->toBe('List tasks')
        ->and($neuronTool->getRequiredProperties())->toBe(['status'])
        ->and($neuronTool->getInputSchema()['properties'])->toHaveKeys(['status', 'limit']);
});

test('adapted tool executes through the ToolGateway', function () {
    $neuronTool = NeuronToolAdapter::adapt($this->tool, $this->gateway, $this->agent, $this->config);

    $neuronTool->setInputs(['status' => 'todo', 'limit' => '5']);
    $neuronTool->execute();

    expect($this->tool->calls)->toBe([['status' => 'todo', 'limit' => 5]])
        ->and(json_decode((string) $neuronTool->getResult(), true))
        ->toBe(['tasks' => ['Write spec'], 'params' => ['status' => 'todo', 'limit' => 5]]);
});

test('agent chat runs tool calls through the gateway and returns the final message', function () {
    $provider = new FakeAIProvider(
        new ToolCallMessage(null, [new ToolCall('task-list', 'call_1', ['status' => 'todo'])]),
        (new AssistantMessage('There is one task: Write spec.'))->setUsage(new Usage(12, 8)),
    );

    $pmAgent = new PMCopilotAgent($this->agent, $this->config, $this->gateway, $this->budgetService);
    $pmAgent->setAgentContext(new AgentContext(projectContext: ['name' => 'Apollo']));
    $pmAgent->setAiProvider($provider);

    $message = $pmAgent->chat(new UserMessage('What tasks are open?'))->getMessage();

    expect($message?->getContent())->toBe('There is one task: Write spec.')
        ->and($message?->getUsage()?->inputTokens)->toBe(12)
        ->and($message?->getUsage()?->outputTokens)->toBe(8)
        ->and($this->tool->calls)->toBe([['status' => 'todo', 'limit' => null]])
        ->and($pmAgent->getAgentContext())->not->toBeNull();

    $provider->assertCallCount(2);
    $provider->assertToolsConfigured(['task-list']);
    $provider->assertSystemPrompt($pmAgent->buildSystemPrompt());
});
