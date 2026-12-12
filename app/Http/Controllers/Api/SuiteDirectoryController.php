<?php

namespace App\Http\Controllers\Api;

use App\Models\Partner;
use App\Oidc\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/suite/directory?q=&limit=: the partners, for another app of JSP-IT Business Suite to fill in its own form,
 * such as a new customer in Quotation Calculator. Read only; every role sees every partner, as on the partner list.
 *
 * The endpoint follows the JSP-IT interoperability standard 1.0.0: errors are {"error", "message"} with the message in
 * the language of Accept-Language. The answer names the application in that language too, for the other app to show.
 */
class SuiteDirectoryController extends SuiteController
{
    public const MAX_QUERY = 100;

    public const DEFAULT_LIMIT = 20;

    public const MAX_LIMIT = 50;

    public function __invoke(Request $request): JsonResponse
    {
        $locale = $this->locale($request);
        $user = $this->person($request);
        if ($user instanceof JsonResponse) {
            return $this->refusal($user, $locale);
        }

        $q = $request->query('q', '');
        if (! is_string($q) || ! mb_check_encoding($q, 'UTF-8') || mb_strlen(trim($q)) > self::MAX_QUERY) {
            return $this->problem(400, 'validation', __('sso.directory.q', ['max' => self::MAX_QUERY], $locale));
        }
        $limit = $request->query('limit', (string) self::DEFAULT_LIMIT);
        if (! is_string($limit) || preg_match('/^\d{1,3}$/', $limit) !== 1 || (int) $limit < 1 || (int) $limit > self::MAX_LIMIT) {
            return $this->problem(400, 'validation', __('sso.directory.limit', ['max' => self::MAX_LIMIT], $locale));
        }

        $items = Partner::query()
            ->search(trim($q))
            ->orderBy('name')
            ->orderBy('id')
            ->limit((int) $limit)
            ->get()
            ->map(fn (Partner $p) => self::entry($p))
            ->values()
            ->all();

        return $this->answer(['name' => __('app.name', [], $locale), 'items' => $items]);
    }

    /**
     * A partner as a directory entry: missing details are empty strings, and each detail is cut to the contract's
     * length.
     *
     * @return array<string, string>
     */
    public static function entry(Partner $partner): array
    {
        return [
            'id' => 'partner:'.$partner->id,
            'name' => self::cut($partner->name, 200),
            'businessId' => self::cut($partner->business_id, 50),
            'contactPerson' => self::cut($partner->contact_person, 150),
            'email' => mb_strlen((string) $partner->email) <= 255 ? (string) $partner->email : '',
            'phone' => self::cut($partner->phone, 50),
            'address' => self::cut($partner->address, 500),
            'url' => Settings::baseUrl().route('partners.show', $partner, false),
        ];
    }

    private static function cut(?string $text, int $max): string
    {
        $text = (string) $text;

        return mb_strlen($text) <= $max ? $text : mb_substr($text, 0, $max);
    }

    /** The answer of person() (401, 403 or 503) in the shape of the interoperability standard. */
    private function refusal(JsonResponse $response, string $locale): JsonResponse
    {
        $challenge = $response->headers->get('WWW-Authenticate');

        $code = str_contains((string) $challenge, 'invalid_token') ? 'invalid_token' : 'unauthorized';

        return match ($response->getStatusCode()) {
            401 => $this->problem(401, $code, __('sso.drafts.errors.'.$code, [], $locale), $challenge),
            503 => $this->problem(503, 'unavailable', __('sso.drafts.errors.unavailable', [], $locale)),
            default => $this->problem(403, 'forbidden', __('sso.directory.forbidden', [], $locale)),
        };
    }

    private function problem(int $status, string $code, string $message, ?string $challenge = null): JsonResponse
    {
        $response = response()->json(['error' => $code, 'message' => $message], $status)->header('Cache-Control', 'no-store');

        return $challenge === null ? $response : $response->header('WWW-Authenticate', $challenge);
    }
}
