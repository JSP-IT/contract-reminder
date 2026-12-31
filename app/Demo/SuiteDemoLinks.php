<?php

namespace App\Demo;

use App\Models\Contract;
use App\Models\DeadlineTask;
use App\Models\TrackedDocument;
use App\Oidc\Settings;
use stdClass;

/**
 * The links between the example records of the suite's apps. An app does not know the others' addresses, so the
 * dashboard carries them: records() gives the pages of the example records that other apps refer to, and set() puts the
 * other apps' pages on the example records here that refer to them. Only rows with the `demo` mark are ever read or
 * changed, and the links go with the example data.
 */
final class SuiteDemoLinks
{
    /** The most links in one request, and the longest address. */
    public const MAX_LINKS = 100;

    public const MAX_URL = 2000;

    /**
     * The links of a request, `{"links": {"<key>": "https://…"}}`, or null for a body that is not that.
     *
     * @return array<string, string>|null
     */
    public static function parse(string $body): ?array
    {
        $json = json_decode($body);
        if (! $json instanceof stdClass || ! ($json->links ?? null) instanceof stdClass) {
            return null;
        }
        $links = get_object_vars($json->links);
        foreach ($links as $url) {
            if (! self::isWebAddress($url)) {
                return null;
            }
        }

        /** @var array<string, string> $links */
        return count($links) <= self::MAX_LINKS ? $links : null;
    }

    private static function isWebAddress(mixed $url): bool
    {
        return is_string($url) && mb_strlen($url) <= self::MAX_URL && preg_match('/[\s<>"\\\\]/', $url) !== 1
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    /**
     * The pages of the example contracts that other apps refer to, those that still exist.
     *
     * @return array<string, string>
     */
    public static function records(): array
    {
        $contracts = [
            // The draft made from the quotation of the club room renovation.
            'contract-clubroom' => Contract::query()->where('demo', true)->where('source_app', 'quotation-calculator'),
            // The maintenance agreement of the housing company.
            'contract-maintenance' => Contract::query()->where('demo', true)->where('reference', SuiteDemoContent::MAINTENANCE_REFERENCE),
        ];
        $records = [];
        foreach ($contracts as $key => $query) {
            $contract = $query->orderBy('id')->first();
            if ($contract !== null) {
                $records[$key] = Settings::baseUrl().route('contracts.show', $contract, false);
            }
        }

        return $records;
    }

    /**
     * Sets the links that are known here and leaves the rest out.
     *
     * @param  array<string, string>  $links
     */
    public static function set(array $links): void
    {
        if (isset($links['quotation-clubroom'])) {
            // The number at the end of the address is the quotation's id there. By it Cashflow Planner sees that the contract
            // takes the place of the quotation (Contract::origin()), so that the sale is in the forecast once.
            $path = (string) parse_url($links['quotation-clubroom'], PHP_URL_PATH);
            Contract::query()->where('demo', true)->where('source_app', 'quotation-calculator')->update([
                'source_url' => $links['quotation-clubroom'],
                'source_id' => preg_match('#/(\d{1,18})/?$#', $path, $m) === 1 ? 'quote:'.$m[1] : null,
            ]);
        }
        if (isset($links['document-clubroom-insurance'])) {
            TrackedDocument::query()->where('demo', true)->where('document_id', SuiteDemoContent::INSURANCE_ID)->update(['url' => $links['document-clubroom-insurance']]);
        }
        if (isset($links['task-contract-deadline'])) {
            DeadlineTask::query()->where('demo', true)->where('task_id', SuiteDemoContent::TASK_ID)->update(['task_url' => $links['task-contract-deadline']]);
        }
    }
}
