<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\JsonResponse;
use App\Http\Request;
use App\Middleware\RequireAdmin;
use App\Middleware\RequireAuthentication;
use App\Repositories\AdminRepository;
use App\Services\CsrfService;
use App\Services\TaskService;
use App\Validation\Pagination;
use App\Validation\TaskInput;

final class TaskController
{
    public function __construct(
        private readonly TaskService $tasks,
        private readonly AdminRepository $admins,
        private readonly RequireAuthentication $authentication,
        private readonly CsrfService $csrf,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->authentication->user($request);
        return new JsonResponse($this->tasks->list($user, $request->query));
    }

    public function show(Request $request, array $parameters): JsonResponse
    {
        $user = $this->authentication->user($request);
        return new JsonResponse(['data' => $this->tasks->show($user, TaskInput::id($parameters['id']))]);
    }

    public function create(Request $request): JsonResponse
    {
        $user = $this->authentication->user($request);
        $this->csrf->verify($request);
        $task = $this->tasks->create($user, $request->json());
        return new JsonResponse(['data' => $task], 201, ['Location' => '/api/tasks/' . $task['id']]);
    }

    public function update(Request $request, array $parameters): JsonResponse
    {
        $user = $this->authentication->user($request);
        $this->csrf->verify($request);
        return new JsonResponse(['data' => $this->tasks->update($user, TaskInput::id($parameters['id']), $request->json())]);
    }

    public function delete(Request $request, array $parameters): JsonResponse
    {
        $user = $this->authentication->user($request);
        $this->csrf->verify($request);
        $this->tasks->delete($user, TaskInput::id($parameters['id']));
        return new JsonResponse(status: 204);
    }

    public function users(Request $request): JsonResponse
    {
        return $this->adminList($request, false);
    }

    public function counts(Request $request): JsonResponse
    {
        return $this->adminList($request, true);
    }

    private function adminList(Request $request, bool $counts): JsonResponse
    {
        $user = $this->authentication->user($request);
        RequireAdmin::check($user);
        $pagination = Pagination::fromQuery($request->query);
        $result = $this->admins->users($pagination, $counts);
        return new JsonResponse(['data' => $result['users'], 'meta' => Pagination::meta($pagination, $result['total'])]);
    }
}
