<?php

namespace App\Http\Controllers\Api\User\Admin\User;

use App\Http\Controllers\Controller;
use App\Models\User\ContentReport;
use App\Services\ContentReportService;
use App\Services\PermissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin panel → Content reports (user.climbing.ge/content_reports).
 * Docs: docs/FUNCTIONS_DOCS/user/content_reports.md
 */
class ContentReportAdminController extends Controller
{
    public function list(Request $request)
    {
        if ($auth = PermissionService::authorize('content_report', 'show')) return $auth;

        $status = $request->query('status', 'open');
        if (!in_array($status, array_merge(ContentReport::STATUSES, ['all']), true)) $status = 'open';

        return response()->json([
            'reports' => ContentReportService::admin_list($status),
            'counts'  => ContentReport::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }

    public function handle(Request $request, $report_id): JsonResponse
    {
        if ($auth = PermissionService::authorize('content_report', 'edit')) return $auth;

        $request->validate(['action' => 'required|in:hide,ban,dismiss']);

        // banning goes through the same permission as the users-list ban button
        if ($request->action === 'ban' && ($auth = PermissionService::authorize('user', 'create_ban'))) return $auth;

        $report = ContentReport::find($report_id);
        if (!$report) return response()->json(['message' => 'Report not found'], 404);

        [$ok, $message] = ContentReportService::handle($report, $request->action, $request->user());
        if (!$ok) return response()->json(['message' => $message], 422);

        return response()->json(['success' => true, 'action' => $message, 'report' => $report->fresh()]);
    }
}
