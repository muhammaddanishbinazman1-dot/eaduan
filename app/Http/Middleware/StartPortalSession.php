<?php

namespace App\Http\Middleware;

use App\Http\Controllers\AssetController;
use App\Http\Controllers\ReportController;
use Closure;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

class StartPortalSession extends StartSession
{
    public const READ_ONLY_REQUEST = 'portal.readOnlySession';

    /** @param Session $session */
    protected function handleStatefulRequest(Request $request, $session, Closure $next): Response
    {
        $isLiveListRefresh = $request->isMethod('GET')
            && $request->routeIs('complaint.index', 'asset.index')
            && $request->header('X-Portal-Live-Refresh') === '1';
        $isReadOnlyFeed = $request->routeIs('notification.feed', 'staff.session.check', 'complaint.history', 'complaint.assets.search');
        // Membuka dialog ialah bacaan. Menukar pilihan aduan dikira sebagai aktiviti staf, seperti sebelumnya.
        $isReadOnlyInventoryDialog = $request->isMethod('GET')
            && $request->routeIs('asset.index')
            && $request->header('X-Asset-Dialog-Activity') !== '1'
            && in_array($request->header('X-Asset-Dialog'), [
                AssetController::INVENTORY_DIALOG, AssetController::INVENTORY_EDIT_RECORDS,
                AssetController::INVENTORY_COMPLAINT_OPTIONS,
            ], true);
        $isBroadcastAuthorization = $request->is('broadcasting/auth')
            && ltrim((string) $request->route()?->getActionName(), '\\') === BroadcastController::class.'@authenticate';

        if (! $isLiveListRefresh && ! $isReadOnlyFeed && ! $isReadOnlyInventoryDialog && ! $isBroadcastAuthorization && ! $this->isReportFragment($request)) {
            return parent::handleStatefulRequest($request, $session, $next);
        }

        // Menyimpan salinan sesi daripada bacaan ini boleh menindih mesej yang baru disimpan oleh permintaan lain.
        $request->attributes->set(self::READ_ONLY_REQUEST, true);
        $request->attributes->set('portalLiveListRefresh', $isLiveListRefresh);
        $request->setLaravelSession($this->startSession($request, $session));

        $response = $next($request);
        $config = $this->manager->getSessionConfig();
        $response->headers->removeCookie('XSRF-TOKEN', $config['path'], $config['domain']);
        // Elakkan respons semakan sesi dan data staf digunakan semula daripada cache HTTP.
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function isReportFragment(Request $request): bool
    {
        if (! $request->isMethod('GET') || ! $request->routeIs('report.index')) {
            return false;
        }

        $fragment = $request->header('X-Report-Fragment');

        return ($fragment === ReportController::GENERATOR_FRAGMENT && $request->query('section', 'laporan') === 'laporan')
            || $fragment === ReportController::ANALYSIS_SECTION_FRAGMENT
            || in_array($fragment, ReportController::ANALYSIS_FILTER_FRAGMENTS, true);
    }
}
