<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer\Auth;

use App\Exceptions\GeneralException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\Auth\RefreshTokenRequest;
use App\Services\Customer\CustomerTokenService;
use Illuminate\Http\JsonResponse;

class RefreshTokenController extends Controller
{
    public function __construct(private readonly CustomerTokenService $tokens) {}

    /**
     * @throws GeneralException
     */
    public function __invoke(RefreshTokenRequest $request): JsonResponse
    {
        return successResponse([
            ...$this->tokens->refresh($request->string('refresh_token')->toString()),
            'token_type' => 'Bearer',
        ]);
    }
}
