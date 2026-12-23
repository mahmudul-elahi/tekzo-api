<?php

declare(strict_types=1);

namespace App\Services\Customer;

use App\Exceptions\GeneralException;
use App\Models\Contact\Contact;
use App\Models\Customer\CustomerRefreshToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Issues, renews and cancels the tokens a customer is signed in with.
 */
class CustomerTokenService
{
    /** A customer who does not come back for this long signs in again. */
    private const int REFRESH_DAYS = 90;

    /** Two open tabs can renew at the same moment, so a used token works a little longer. */
    private const int REUSE_GRACE_SECONDS = 30;

    /**
     * @return array{access_token: string, refresh_token: string, expires_in: int}
     */
    public function issue(Contact $customer, ?string $family = null): array
    {
        $accessToken = $customer->createToken("customer-{$customer->id}-token");
        $refreshToken = Str::random(64);

        CustomerRefreshToken::query()->create([
            'contact_id' => $customer->id,
            'family' => $family ?? (string) Str::uuid(),
            'token_hash' => hash('sha256', $refreshToken),
            'access_token_id' => $accessToken->accessToken->id,
            'expires_at' => now()->addDays(self::REFRESH_DAYS),
        ]);

        return [
            'access_token' => $accessToken->plainTextToken,
            'refresh_token' => $refreshToken,
            'expires_in' => (int) config('sanctum.expiration') * 60,
        ];
    }

    /**
     * Swap a refresh token for new tokens. One that is used again later may have been stolen, so
     * everything that came from the same sign-in is cancelled.
     *
     * @return array{access_token: string, refresh_token: string, expires_in: int}
     *
     * @throws GeneralException 401 when the token is unknown, expired, already used or cancelled
     */
    public function refresh(string $refreshToken): array
    {
        $tokens = DB::transaction(function () use ($refreshToken): ?array {
            $token = CustomerRefreshToken::query()
                ->where('token_hash', hash('sha256', $refreshToken))
                ->lockForUpdate()
                ->first();

            if (! $token instanceof CustomerRefreshToken || $token->expires_at->isPast()) {
                return null;
            }

            if ($token->used_at?->lt(now()->subSeconds(self::REUSE_GRACE_SECONDS))) {
                $this->cancelFamily($token);

                return null;
            }

            if (! $token->contact instanceof Contact) {
                return null;
            }

            if ($token->used_at === null) {
                $token->update(['used_at' => now()]);
            }

            return $this->issue($token->contact, $token->family);
        });

        return $tokens ?? throw new GeneralException('Your session has ended. Please log in again.', 401);
    }

    /**
     * Sign out of this session: its access and refresh tokens stop working.
     */
    public function cancelCurrent(Contact $customer): void
    {
        $accessToken = $customer->currentAccessToken();
        $refreshToken = CustomerRefreshToken::query()->where('access_token_id', $accessToken->id)->first();

        if ($refreshToken instanceof CustomerRefreshToken) {
            $this->cancelFamily($refreshToken);
        }

        $accessToken->delete();
    }

    /**
     * Sign out everywhere except this session.
     */
    public function cancelOthers(Contact $customer): void
    {
        $currentId = $customer->currentAccessToken()?->id;
        $family = $currentId
            ? CustomerRefreshToken::query()->where('access_token_id', $currentId)->value('family')
            : null;

        CustomerRefreshToken::query()
            ->where('contact_id', $customer->id)
            ->when($family, fn ($query) => $query->where('family', '!=', $family))
            ->delete();
        $customer->tokens()->when($currentId, fn ($query) => $query->where('id', '!=', $currentId))->delete();
    }

    public function cancelAll(Contact $customer): void
    {
        CustomerRefreshToken::query()->where('contact_id', $customer->id)->delete();
        $customer->tokens()->delete();
    }

    private function cancelFamily(CustomerRefreshToken $token): void
    {
        $family = CustomerRefreshToken::query()->where('family', $token->family);

        $token->contact?->tokens()->whereIn('id', $family->clone()->pluck('access_token_id'))->delete();
        $family->delete();
    }
}
