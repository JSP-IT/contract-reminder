<?php

namespace App\Http\Controllers\Api;

use App\Deadlines\DeadlineBoard;
use App\Deadlines\DeadlineItem;
use App\Enums\DeadlineType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\User;
use App\Oidc\InvalidToken;
use App\Oidc\LinkingRefused;
use App\Oidc\OidcClient;
use App\Oidc\ProviderUnavailable;
use App\Oidc\Settings;
use App\Oidc\UserLinker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/suite/summary: the numbers that the JSP Business Suite dashboard shows for this application (integration
 * contract 1). The caller sends the person's access token from the provider; the numbers are counted with the
 * person's own permissions, exactly as the dashboard and the deadline list count them.
 */
class SuiteSummaryController extends Controller
{
    public const CONTRACT = 1;

    /** Days ahead that the "within 30 days" items count, like the dashboard's "needs attention" list. */
    public const DAYS = 30;

    public function __invoke(Request $request, OidcClient $oidc, UserLinker $linker, DeadlineBoard $board): JsonResponse
    {
        abort_unless(Settings::enabled(), 404);

        $token = $request->bearerToken();
        if ($token === null || trim($token) === '') {
            return $this->error(401, 'missing bearer token', 'Bearer');
        }
        try {
            $claims = $oidc->verifyAccessToken(trim($token));
        } catch (ProviderUnavailable) {
            return $this->error(503, 'single sign-on provider is not reachable');
        } catch (InvalidToken) {
            return $this->error(401, 'invalid token', 'Bearer error="invalid_token"');
        }

        $role = UserRole::fromProviderRoles($claims->roles);
        if ($role === null) {
            return $this->error(403, 'no access');
        }
        try {
            $user = $linker->link($claims, $role);
        } catch (LinkingRefused) {
            return $this->error(403, 'no access');
        }
        if (! $user->is_active) {
            return $this->error(403, 'no access');
        }

        $locale = $request->getPreferredLanguage([config('app.locale'), ...array_diff(config('app.supported_locales'), [config('app.locale')])]);

        return response()->json([
            'contract' => self::CONTRACT,
            'app' => Settings::clientId(),
            'items' => $this->items($user, $board, (string) $locale),
        ])->header('Cache-Control', 'no-store');
    }

    /** @return list<array{id: string, label: string, value: int, tone: string, url: string}> */
    private function items(User $user, DeadlineBoard $board, string $locale): array
    {
        $today = today();
        // The same deadlines as on the dashboard: those that need action, overdue ones included.
        $open = $board->open($user, $today, self::DAYS, [DeadlineType::Notice, DeadlineType::Decision, DeadlineType::Expiry, DeadlineType::Review]);
        $urgency = fn (DeadlineItem $i) => $i->deadline->urgency($today);
        $overdue = $open->filter(fn (DeadlineItem $i) => $urgency($i) === Urgency::Overdue)->count();
        $upcoming = $open->reject(fn (DeadlineItem $i) => $urgency($i) === Urgency::Overdue);
        $notice = $upcoming->filter(fn (DeadlineItem $i) => $i->deadline->type === DeadlineType::Notice)->count();
        $active = DeadlineBoard::visibleOpenContracts(Contract::query(), $user)->count();

        $base = Settings::baseUrl();
        $item = fn (string $id, int $value, string $tone, string $path) => [
            'id' => $id,
            'label' => __('sso.summary.'.$id, [], $locale),
            'value' => $value,
            'tone' => $value === 0 ? 'neutral' : $tone,
            'url' => $base.$path,
        ];

        return [
            $item('overdue', $overdue, 'danger', route('deadlines', ['range' => self::DAYS], false)),
            $item('notice_due', $notice, 'warning', route('deadlines', ['range' => self::DAYS, 'type' => DeadlineType::Notice->value], false)),
            $item('due_soon', $upcoming->count(), 'warning', route('deadlines', ['range' => self::DAYS], false)),
            $item('active_contracts', $active, 'neutral', route('contracts.index', [], false)),
        ];
    }

    private function error(int $status, string $message, ?string $challenge = null): JsonResponse
    {
        $response = response()->json(['message' => $message], $status)->header('Cache-Control', 'no-store');

        return $challenge === null ? $response : $response->header('WWW-Authenticate', $challenge);
    }
}
