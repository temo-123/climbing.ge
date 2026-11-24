<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ContentReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * POST /api/content_report — public (guests can report), throttled 10/min per IP.
 * No reCAPTCHA: a report must always go through (App Store 1.2).
 * Docs: docs/FUNCTIONS_DOCS/user/content_reports.md
 */
class ContentReportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'type'    => 'required|string|in:' . implode(',', ContentReportService::TYPES),
            'id'      => 'required|integer|min:1',
            'reason'  => 'required|string|in:' . implode(',', ContentReportService::REASONS),
            'details' => 'nullable|string|max:500',
            'email'   => 'nullable|email|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        $content = ContentReportService::find_content($data['type'], (int) $data['id']);
        if (!$content) {
            return response()->json(['message' => 'Content not found'], 404);
        }

        // dual-flow route → sanctum guard, never auth()
        $reporter = auth('sanctum')->user();

        [$status, $code] = ContentReportService::create($data, $reporter, (string) $request->ip(), $content);

        return response()->json(['status' => $status], $code);
    }
}
