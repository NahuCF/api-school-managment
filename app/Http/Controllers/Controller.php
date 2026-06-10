<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;

abstract class Controller
{
    use AuthorizesRequests;

    protected function error(string $message, string $messageCode, int $status = 422): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'message_code' => $messageCode,
        ], $status);
    }

    protected function data(mixed $data): JsonResponse
    {
        return response()->json(['data' => $data]);
    }
}
