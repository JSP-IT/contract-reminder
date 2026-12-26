<?php

namespace App\Http\Controllers\Api;

use App\Demo\SuiteDemo;
use App\Demo\SuiteDemoLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/suite/demo: the demo data of the JSP-IT Business Suite (integration contract 1). GET tells whether demo data is
 * there (any role); POST adds a fresh set and DELETE removes it again (administrators only). The demo rows are marked
 * in the database, so DELETE removes them and nothing else. PUT /api/suite/demo/links links them to the example records of
 * the other apps, and every answer has the pages of the records that other apps refer to (see SuiteDemoLinks).
 */
class SuiteDemoController extends SuiteController
{
    public function show(Request $request, SuiteDemo $demo): JsonResponse
    {
        $user = $this->person($request);

        return $user instanceof JsonResponse ? $user : $this->state($demo);
    }

    /** POST /api/suite/demo?tz=<IANA zone>: in the language of Accept-Language, with dates relative to today in tz. */
    public function store(Request $request, SuiteDemo $demo): JsonResponse
    {
        $user = $this->administrator($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $zone = $this->zone($request);
        if ($zone instanceof JsonResponse) {
            return $zone;
        }

        $demo->add($user, $zone, $this->locale($request));

        return $this->state($demo);
    }

    public function destroy(Request $request, SuiteDemo $demo): JsonResponse
    {
        $user = $this->administrator($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $demo->remove();

        return $this->state($demo);
    }

    /** PUT /api/suite/demo/links: the pages of other apps' example records, for the example records here. */
    public function links(Request $request, SuiteDemo $demo): JsonResponse
    {
        $user = $this->administrator($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $links = SuiteDemoLinks::parse($request->getContent());
        if ($links === null) {
            return $this->error(400, 'invalid links');
        }
        SuiteDemoLinks::set($links);

        return $this->state($demo);
    }

    private function state(SuiteDemo $demo): JsonResponse
    {
        $items = $demo->count();

        $records = SuiteDemoLinks::records();

        return $this->answer(['demo' => ['present' => $items > 0, 'items' => $items] + ($records === [] ? [] : ['records' => $records])]);
    }
}
