<?php

namespace App\Http\Controllers;

use App\Models\Athlete;
use App\Models\Campaign;
use App\Models\TestingSession;
use App\Models\User;
use App\Reports\ReportPdf;
use App\Reports\TestingReports;
use App\Testing\Progression;
use App\Testing\TestingAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF Testing reports (ported from the Hub): a finalised session (in full, or its graphs
 * alone), or one athlete across a campaign's finalised sessions. Read-only; testers, admins and the super admin (the policies).
 *
 * Delivery follows DocumentDownloadController, because the Android app has no download
 * handler: on S3 (Laravel Cloud) the PDF is written to private storage under an unguessable
 * name and the response redirects to a 5-minute signed URL; on the local disk it is streamed.
 * Stored reports are deleted after an hour by `testing:prune-reports`.
 *
 * Every download is written to the Testing log once the PDF has rendered, so a failed render
 * logs nothing.
 */
class TestingReportController extends Controller
{
    public function __construct(
        private readonly TestingReports $reports,
        private readonly ReportPdf $pdf,
    ) {
        //
    }

    public function session(Request $request, int $campaign, int $session): Response
    {
        $model = TestingSession::query()->where('campaign_id', $campaign)->findOrFail($session);
        Gate::authorize('view', $model);

        // Only the frozen record is exported.
        abort_unless($model->isFinalised(), 403, __('Only finalised sessions can be exported.'));

        $data = $this->reports->session($model);
        $bytes = $this->pdf->render('reports.session', $data);
        $filename = Str::slug($data['campaign']->name.' '.$model->title).'-'.$model->session_date->toDateString().'.pdf';

        TestingAudit::record($this->user($request), TestingAudit::REPORT_DOWNLOADED, $model, [
            'report' => 'session',
            'campaign_id' => $model->campaign_id,
            'session_id' => $model->id,
            'session' => $model->title,
            'athletes' => $data['rows']->count(),
        ]);

        return $this->deliver($bytes, $filename);
    }

    /** Just the graphs of a finalised session (overall grades, then each test by gender). */
    public function sessionGraphs(Request $request, int $campaign, int $session): Response
    {
        $model = TestingSession::query()->where('campaign_id', $campaign)->findOrFail($session);
        Gate::authorize('view', $model);

        abort_unless($model->isFinalised(), 403, __('Only finalised sessions can be exported.'));

        $data = $this->reports->sessionGraphs($model);
        $bytes = $this->pdf->render('reports.session-graphs', $data);
        $filename = Str::slug($data['campaign']->name.' '.$model->title.' graphs').'-'.$model->session_date->toDateString().'.pdf';

        TestingAudit::record($this->user($request), TestingAudit::REPORT_DOWNLOADED, $model, [
            'report' => 'session_graphs',
            'campaign_id' => $model->campaign_id,
            'session_id' => $model->id,
            'session' => $model->title,
            'athletes' => $data['athletes'],
        ]);

        return $this->deliver($bytes, $filename);
    }

    public function athlete(Request $request, int $campaign, int $athlete, Progression $progression): Response
    {
        $model = Campaign::query()->findOrFail($campaign);
        Gate::authorize('view', $model);

        $athleteModel = Athlete::withTrashed()->findOrFail($athlete);

        // Only athletes with a result in this campaign's finalised sessions (as on the page).
        abort_if($progression->forAthlete($model, $athleteModel->id) === [], 404);

        $bytes = $this->pdf->render('reports.athlete', $this->reports->athlete($model, $athleteModel));
        $filename = Str::slug($athleteModel->full_name.' '.$model->name).'-'.now()->toDateString().'.pdf';

        TestingAudit::record($this->user($request), TestingAudit::REPORT_DOWNLOADED, $athleteModel, [
            'report' => 'athlete',
            'campaign_id' => $model->id,
            'campaign' => $model->name,
            'athlete_id' => $athleteModel->id,
        ]);

        return $this->deliver($bytes, $filename);
    }

    /**
     * On S3, store privately and redirect to a short-lived signed URL (the Android app can open
     * that; it cannot save a download from the app's own address). Locally, stream it.
     */
    private function deliver(string $bytes, string $filename): Response
    {
        $diskName = config('filesystems.default');

        if (config("filesystems.disks.{$diskName}.driver") === 's3') {
            $disk = Storage::disk($diskName);
            $path = ReportPdf::STORAGE_DIRECTORY.'/'.Str::random(40).'.pdf';
            $disk->put($path, $bytes);

            return redirect()->away($disk->temporaryUrl($path, now()->addMinutes(5), [
                'ResponseContentType' => 'application/pdf',
                'ResponseContentDisposition' => 'attachment; filename="'.addslashes($filename).'"',
            ]));
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.addslashes($filename).'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
