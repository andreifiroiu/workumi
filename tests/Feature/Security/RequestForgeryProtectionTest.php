<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\TokenMismatchException;

/*
 * The framework skips CSRF checks entirely while unit tests run, so the
 * HTTP tests never exercise them. This drives the middleware directly with
 * that bypass turned off, using the except list from bootstrap/app.php.
 */

function requestForgeryMiddleware(): PreventRequestForgery
{
    return new class(app(), app('encrypter')) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    };
}

/**
 * @param  array<string, string>  $server
 * @param  array<string, string>  $parameters
 */
function postThroughRequestForgeryMiddleware(string $uri, array $server = [], array $parameters = []): Response
{
    $request = Request::create($uri, 'POST', $parameters, [], [], $server);
    $request->setLaravelSession($session = app('session.store'));
    $session->start();

    return requestForgeryMiddleware()->handle($request, fn () => new Response('ok'));
}

test('a cross-site post without a token is rejected', function () {
    postThroughRequestForgeryMiddleware('/settings/profile', ['HTTP_SEC_FETCH_SITE' => 'cross-site']);
})->throws(TokenMismatchException::class);

test('a post without the Sec-Fetch-Site header or a token is rejected', function () {
    postThroughRequestForgeryMiddleware('/settings/profile');
})->throws(TokenMismatchException::class);

test('a cross-site post with a valid token is accepted', function () {
    $session = app('session.store');
    $session->start();

    $response = postThroughRequestForgeryMiddleware(
        '/settings/profile',
        ['HTTP_SEC_FETCH_SITE' => 'cross-site'],
        ['_token' => $session->token()],
    );

    expect($response->getContent())->toBe('ok');
});

test('a same-origin post is accepted on its Sec-Fetch-Site header alone', function () {
    $response = postThroughRequestForgeryMiddleware('/settings/profile', ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

    expect($response->getContent())->toBe('ok');
});

test('endpoints called by other servers are exempt from the token check', function (string $uri) {
    $response = postThroughRequestForgeryMiddleware($uri, ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

    expect($response->getContent())->toBe('ok');
})->with([
    'mcp' => '/mcp',
    'mailgun inbound webhook' => '/webhooks/mailgun/inbound',
]);
