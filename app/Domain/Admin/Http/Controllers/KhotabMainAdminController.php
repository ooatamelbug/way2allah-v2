<?php

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Actions\Khotab\InsertKhotabAuthorAction;
use App\Domain\Admin\Actions\Khotab\KhotabPendingComments;
use App\Domain\Admin\Actions\Khotab\KhotabRepairSweepRun;
use App\Domain\Admin\Contextual\ContextualReturn;
use App\Domain\Admin\Http\Requests\Khotab\StoreKhotabAuthorRequest;
use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * OLD public admin parity — Khotab Main (`khotab-video.htm` /
 * `khotab-audio.htm`, OLD `Department2()` + `admincp.htm`). Production = the
 * OLD working copy (owner, 2026-10-21). OLD's fourth link «ملفات مفقودة»
 * (`KhotabListDown`) had no handler anywhere and is not reproduced.
 *
 * `{media}` is the Main page the panel was on (`video` | `audio`); it decides
 * where the admin lands. Every mutation is an action class (authorized,
 * transactional, audited) and a non-GET request.
 */
class KhotabMainAdminController
{
    /** «أضـــف شـــيـــخ» — OLD InsertAuthor() + insert_author.htm (without its never-read image field). */
    public function createAuthor(string $media): View
    {
        return view('admin.khotab.main.author-create', ['media' => $media]);
    }

    /** OLD redirected to the new author's VIDEO page; here, the page of the Main the admin came from. */
    public function storeAuthor(StoreKhotabAuthorRequest $request, string $media, InsertKhotabAuthorAction $action): RedirectResponse
    {
        $id = $action->execute($this->actor(), $request->validated(), $request->ip());

        return redirect()->to('/khotab-'.$media.'-'.$id.'.htm')->with(ContextualReturn::FLASH, 'تمت إضافة الداعية');
    }

    /**
     * «إصــــلاح الـــعــدادات» — every author (D22), now ONE explicit action (Phase 6C): the control's POST (with its
     * confirmation) starts a run — or, when this session has an unfinished one, keeps it (never restarted) — and opens
     * the progress page, whose script drives the automatic sequential steps ({@see repairCountsStep()}). This request
     * itself repairs nothing.
     */
    public function repairCounts(Request $request, string $media, KhotabRepairSweepRun $run): RedirectResponse
    {
        // D38: «متابعة الإصلاح بعد الانقطاع» posts `recover` — the only way to continue a run whose last step is uncertain.
        $request->boolean('recover')
            ? $run->recover($request->session(), $this->actor())
            : $run->start($request->session(), $this->actor(), $media);

        return redirect()->route('admin.khotab.main.repair-counts.show', ['media' => $media])->with('khotab_repair_autostart', true);
    }

    /** The progress page: the run's status, phase, progress, failures and reconciliation; never runs a step itself. */
    public function repairCountsShow(Request $request, string $media, KhotabRepairSweepRun $run): View
    {
        $state = $run->current($request->session(), $this->actor());

        return view('admin.khotab.main.repair-counts', [
            'media' => $media,
            'state' => $state === null ? null : KhotabRepairSweepRun::view($state),
            'expired' => $run->expired($request->session(), $this->actor()),
            'autostart' => (bool) $request->session()->get('khotab_repair_autostart', false),
        ]);
    }

    /** One step of the run (JSON): executed at most once per sequence number, one at a time ({@see KhotabRepairSweepRun}). */
    public function repairCountsStep(Request $request, string $media, KhotabRepairSweepRun $run): JsonResponse
    {
        $data = $request->validate(['run_id' => ['required', 'string', 'max:64'], 'seq' => ['required', 'integer', 'min:0']]);
        // A step stops between two authors at its budget; a dropped connection does not interrupt it (its result is
        // kept and replayed to the retried request).
        ignore_user_abort(true);
        set_time_limit(0);
        $result = $run->step($request->session(), $this->actor(), (string) $data['run_id'], (int) $data['seq'], $request->ip());

        return response()->json($result['body'], $result['status']);
    }

    /**
     * «تعليقات تنتظر النشر» — OLD WaitingList(0, 1, page): every pending
     * comment, oldest first, 30 a page, with working page links (OLD's held a
     * literal `{PAGE}`). An empty queue sends the admin back to Main, as OLD
     * left its queue when nothing was pending.
     */
    public function comments(Request $request, string $media, AdminRecordAuthorizer $authorizer): View|RedirectResponse
    {
        $total = KhotabPendingComments::count();
        if ($total === 0) {
            return redirect()->to('/khotab-'.$media.'.htm')->with(ContextualReturn::FLASH, 'لا توجد تعليقات تنتظر النشر');
        }

        $perPage = KhotabPendingComments::PER_PAGE;
        $page = min(max(1, (int) $request->query('page', 1)), (int) ceil($total / $perPage));

        $rows = DB::connection('main')->table('nuke_islamic_comments as c')
            ->leftJoin('nuke_islamic_khotab as k', 'k.id', '=', 'c.khid')
            ->where('c.view', 0)
            ->orderBy('c.id')
            ->forPage($page, $perPage)
            ->get(['c.id', 'c.khid', 'c.uid', 'c.uname', 'c.uemail', 'c.comment', 'c.code', 'k.title as item_title']);

        $actor = $this->actor();

        return view('admin.khotab.main.comments', [
            'media' => $media,
            'comments' => new LengthAwarePaginator($rows, $total, $perPage, $page, ['path' => $request->url()]),
            'total' => $total,
            'canPublish' => $authorizer->allows($actor, 'khotab.approvecomment'),
            'canHide' => $authorizer->allows($actor, 'khotab.delcomment'),
        ]);
    }

    /** «موافق» — OLD AddComments(): every row's choice at once; back to the same page of the queue. */
    public function moderateComments(Request $request, string $media, KhotabPendingComments $queue): RedirectResponse
    {
        $data = $request->validate([
            'Comment' => ['nullable', 'array'],
            'Comment.*' => ['in:0,1,2'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $result = $queue->moderate($this->actor(), $data['Comment'] ?? [], $request->ip());

        return redirect()->route('admin.khotab.main.comments', ['media' => $media, 'page' => (int) ($data['page'] ?? 1)])
            ->with('success', "تم نشر {$result['published']} ومسح {$result['hidden']} تعليق");
    }

    private function actor(): AdminUser
    {
        $admin = auth('admin')->user();

        abort_unless($admin instanceof AdminUser, 401);

        return $admin;
    }
}
