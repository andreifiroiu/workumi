<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Contracts\Tools\ToolInterface;
use App\Models\AgentConfiguration;
use App\Models\AIAgent;
use App\Services\ToolGateway;
use NeuronAI\Tools\Tool;

/**
 * NeuronAI tool that executes a Workumi tool through the ToolGateway.
 *
 * NeuronAI 4 made Tool abstract, so the adapter builds tools from this class
 * instead of Tool::make()->setCallable(). Execution is routed through
 * ToolGateway to preserve permission/budget/audit enforcement.
 */
class NeuronGatewayTool extends Tool
{
    public function __construct(
        protected ToolInterface $workumiTool,
        protected ToolGateway $gateway,
        protected AIAgent $agent,
        protected AgentConfiguration $agentConfiguration,
    ) {
        $this->name = $workumiTool->name();
        $this->description = $workumiTool->description();
    }

    /**
     * NeuronAI passes each declared property as a named argument, so the
     * variadic collects them into an associative array of the actual values.
     */
    public function __invoke(mixed ...$inputs): string
    {
        $result = $this->gateway->execute($this->agent, $this->agentConfiguration, $this->workumiTool->name(), $inputs);

        return $result->success
            ? (string) json_encode($result->data)
            : "Error: {$result->error}";
    }
}
