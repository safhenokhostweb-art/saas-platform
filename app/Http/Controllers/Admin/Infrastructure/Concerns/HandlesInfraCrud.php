<?php

namespace App\Http\Controllers\Admin\Infrastructure\Concerns;

use App\Helpers\Jalali;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait HandlesInfraCrud
{
    /**
     * Normalize Jalali (e.g. 1405/09/10 [14:30]) or Gregorian ISO (2026-12-01)
     * date strings into DB date/datetime strings.
     */
    protected function normalizeInfraDates(array $data, array $fields, bool $withTime = false): array
    {
        $persianMap = ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9'];

        foreach ($fields as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $raw = trim(strtr((string) ($data[$field] ?? ''), $persianMap));
            if ($raw === '') {
                $data[$field] = null;
                continue;
            }

            $parts = preg_split('/\s+/', $raw, 2);
            $datePart = $parts[0] ?? '';
            $timePart = $parts[1] ?? null;

            $carbon = null;
            if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $datePart, $m)) {
                $year = (int) $m[1];
                if ($year >= 1900) {
                    $carbon = Carbon::createFromDate($year, (int) $m[2], (int) $m[3]);
                } else {
                    $carbon = Jalali::toCarbon($datePart);
                }
            } else {
                $carbon = Jalali::toCarbon($datePart);
            }

            if ($carbon && $withTime && $timePart && preg_match('/^(\d{1,2}):(\d{2})/', $timePart, $tm)) {
                $carbon->setTime((int) $tm[1], (int) $tm[2]);
            }

            $data[$field] = $carbon ? $carbon->format($withTime ? 'Y-m-d H:i:s' : 'Y-m-d') : null;
        }

        return $data;
    }

    /**
     * Return JSON for pure AJAX modal requests, or standard redirect (which
     * InfraTabMiddleware turns into JSON for X-Infra-Tab requests).
     */
    protected function infraCrudSuccess(Request $request, string $redirectRoute, string $message, mixed $item = null): JsonResponse|RedirectResponse
    {
        $isInfraTab = $request->header('X-Infra-Tab') === '1' || $request->boolean('_infra_tab');

        if ($request->expectsJson() && !$isInfraTab) {
            return response()->json([
                'ok'      => true,
                'message' => $message,
                'item'    => $item,
            ]);
        }

        return redirect()->route($redirectRoute)->with('success', $message);
    }
}
