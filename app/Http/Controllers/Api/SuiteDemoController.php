<?php

namespace App\Http\Controllers\Api;

use App\Demo\SuiteDemo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/suite/demo: the demo data of the JSP-IT Business Suite (integration contract 1). GET tells whether demo data is
 * there (any role); POST adds a fresh set and DELETE removes it again (administrators only). The demo rows are marked
 * in the database, so DELETE removes them and nothing else.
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

    private function state(SuiteDemo $demo): JsonResponse
    {
        $items = $demo->count();

        return $this->answer(['demo' => ['present' => $items > 0, 'items' => $items]]);
    }
}
