<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use App\Services\UserService;
use Illuminate\Http\Response;


class UserController extends Controller
{
    public function __construct(protected UserService $userService) {}

    /**
     * @return ResponseFactory|Application|Response
     */
    public function index(): Application|Response|ResponseFactory
    {
        return $this->json($this->userService->index());

    }

    public function store(Request $request): Application|Response|ResponseFactory
    {
        $this->userService->create($request->all());
        return $this->jsonSuccess('Successfully created user');
    }
}
