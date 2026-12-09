<?php

namespace FluentEvent\App\Http\Controllers;

use FluentEvent\App\Services\ReportService;
use FluentEvent\App\Http\Requests\ReportRequest;
use FluentEvent\Framework\Http\Request\Request;

class ReportController extends Controller
{
    public function getReports()
    {
        $data = ReportService::getStats();
        $data['ongoing_events'] = ReportService::getOngoingEvents();
        $data['upcoming_events'] = ReportService::withSeatCounts(ReportService::getUpcomingEvents(5));
        $data['happening_now'] = ReportService::getHappeningNow();
        $data['getting_started'] = ReportService::getGettingStarted();
        $data['recent_activities'] = ReportService::getActivities(ReportService::ACTIVITY_TYPES, 1, 6)['items'];

        return $data;
    }

    public function getGuestTrends(Request $request)
    {
        [$start, $end] = ReportRequest::resolveRange($request);

        return ReportService::getGuestTrends($start, $end);
    }

    // The Activities page: one type or all, a page at a time.
    public function getActivities(Request $request)
    {
        $page = max(1, (int) $request->getSafe('page', 'intval', 1));
        $perPage = ReportRequest::perPage($request);
        $result = ReportService::getActivities(ReportRequest::activityTypes($request), $page, $perPage);

        return [
            'activities' => $result['items'],
            'total'      => $result['total'],
            'page'       => $page,
            'per_page'   => $perPage,
        ];
    }
}
