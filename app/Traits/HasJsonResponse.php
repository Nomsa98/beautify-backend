<?php

namespace App\Traits;

use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Foundation\Application;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as ResponseAlias;

trait HasJsonResponse
{

    /**
     * @param array $data
     * @param int $code
     * @return Application|Response|ResponseFactory
     */
    public function json(array $data, int $code = ResponseAlias::HTTP_OK): Application|Response|ResponseFactory
    {
        return response($data, $code);
    }

    /**
     * @param JsonResource $resource
     * @return Application|Response|ResponseFactory
     */
    public function jsonResource(JsonResource $resource): Application|Response|ResponseFactory
    {
        return response($resource,ResponseAlias::HTTP_OK);
    }

    /**
     * @param string $message
     * @param array $data
     * @return ResponseFactory|Application|Response
     */
    public function jsonSuccess(string $message = 'Operation performed successfully', array $data = []): Application|Response|ResponseFactory
    {
        $response = ['success' => true, 'message' => $message];

        if (!empty($data)) {
            $response = array_merge($response, $data);
        }

        return response($response, ResponseAlias::HTTP_OK);
    }

    /**
     * @param string $message
     * @return ResponseFactory|Application|Response
     */
    public function jsonNotFound(string $message = 'Resource not found'): Application|Response|ResponseFactory
    {
        return response(['error' => $message], ResponseAlias::HTTP_NOT_FOUND);
    }

    /**
     * @param string $message
     * @return ResponseFactory|Application|Response
     */
    public function jsonServerError(string $message = 'Internal server error'): Application|Response|ResponseFactory
    {
        return response(['message' => $message], ResponseAlias::HTTP_INTERNAL_SERVER_ERROR);
    }

    /**
     * @param string $message
     * @return ResponseFactory|Application|Response
     */
    public function jsonUnAuthorized(string $message = 'Unauthorized'): Application|Response|ResponseFactory
    {
        return response(['message' => $message], ResponseAlias::HTTP_UNAUTHORIZED);
    }

    /**
     * @param string $message
     * @return ResponseFactory|Application|Response
     */
    public function jsonBadRequest(string $message = 'Bad Request'): Application|Response|ResponseFactory
    {
        return response(['message' => $message], ResponseAlias::HTTP_BAD_REQUEST);
    }

}

