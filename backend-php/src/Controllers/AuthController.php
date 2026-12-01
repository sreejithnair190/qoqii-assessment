<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\AuthCookies;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Middleware\RequireAuthentication;
use App\Services\AuthService;
use App\Services\CsrfService;

final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly CsrfService $csrf,
        private readonly AuthCookies $cookies,
        private readonly RequireAuthentication $authentication,
    ) {
    }

    public function csrf(Request $request): JsonResponse
    {
        $csrf = $this->csrf->issue($request->cookie(AuthCookies::SESSION));
        return new JsonResponse(['data' => ['csrf_token' => $csrf['token']]], headers: [
            'Set-Cookie' => [$this->cookies->make(AuthCookies::CSRF, $csrf['token'], $csrf['expires'])],
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $this->csrf->verify($request);
        return new JsonResponse(['data' => $this->auth->register($request->json())], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $this->csrf->verify($request);
        $session = $this->auth->login($request->json(), $request->cookie(AuthCookies::SESSION));
        $csrf = $this->csrf->issue($session['token']);
        return new JsonResponse(['data' => [
            'user' => $session['user'],
            'csrf_token' => $csrf['token'],
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $session['expires']),
        ]], headers: ['Set-Cookie' => [
            $this->cookies->make(AuthCookies::SESSION, $session['token'], $session['expires']),
            $this->cookies->make(AuthCookies::CSRF, $csrf['token'], $csrf['expires']),
        ]]);
    }

    public function me(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->authentication->user($request)]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authentication->user($request);
        $this->csrf->verify($request);
        $this->auth->logout($request->cookie(AuthCookies::SESSION));
        return new JsonResponse(status: 204, headers: ['Set-Cookie' => [
            $this->cookies->clear(AuthCookies::SESSION),
            $this->cookies->clear(AuthCookies::CSRF),
        ]]);
    }
}
