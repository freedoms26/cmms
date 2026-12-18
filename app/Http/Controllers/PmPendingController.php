<?php

namespace App\Http\Controllers;

use App\Models\PmPendingItem;
use App\Models\PmPendingKeyword;
use App\Models\PMSchedule;
use App\Models\Sparepart;
use App\Services\PmPendingItemService;
use App\Services\PmPendingRemarks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * PM Pending: finished-PM remarks that read like work left over, and the
 * items tracked from them through the PR flow. Every role of the module
 * may view its own area; only ADMIN, or a KOORDINATOR of the PM's area,
 * may track, ignore, update or reopen. The keyword list is shared by all
 * areas; ADMIN and KOORDINATOR may add or remove words.
 */
class PmPendingController extends Controller
{
    public const TABS = ['review', 'tracked', 'closed', 'keywords'];

    public function index(Request $request, PmPendingRemarks $remarks): View
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'review';
        $seesAllAreas = $user->seesAllAreas();

        $filters = [
            'area' => $seesAllAreas ? $request->query('area') : null,
            'machine' => trim((string) $request->query('machine')) ?: null,
            'q' => trim((string) $request->query('q')) ?: null,
            'from' => $this->date($request->query('from')),
            'to' => $this->date($request->query('to')),
            'status' => in_array($request->query('status'), PmPendingItem::OPEN_STATUSES, true) ? $request->query('status') : null,
        ];

        // The review list reads remarks, so it defaults to a recent period to stay quick.
        if ($tab === 'review' && ! $request->has('from')) {
            $filters['from'] = now()->subMonths(PmPendingRemarks::DEFAULT_MONTHS)->toDateString();
        }

        $rows = null;
        $error = false;

        try {
            $rows = match ($tab) {
                'review' => $remarks->candidates($user, $filters, max(1, (int) $request->query('page', 1)))->withQueryString(),
                'tracked' => $this->items($user, $filters, open: true),
                'closed' => $this->items($user, $filters, open: false),
                'keywords' => PmPendingKeyword::with('creator:id,name')->orderBy('keyword')->get(),
            };
        } catch (Throwable $e) {
            report($e);
            $error = true;
        }

        $trackedCount = PmPendingItem::open()->visibleToUser($user, $filters['area'])->count();
        $canManage = $user->isAdmin() || $user->isKoordinator();

        return view('pm-pending.index', [
            'tab' => $tab,
            'rows' => $rows,
            'error' => $error,
            'filters' => $filters,
            'trackedCount' => $trackedCount,
            'canManage' => $canManage,
            'areas' => $seesAllAreas ? $user->selectableAreaNames() : collect(),
            'spareparts' => $canManage && in_array($tab, ['review', 'tracked'], true) ? $this->spareparts() : collect(),
            'remarks' => $remarks,
        ]);
    }

    public function track(Request $request, PMSchedule $pmSchedule, PmPendingItemService $service): RedirectResponse
    {
        $this->authorizePm($request, $pmSchedule);

        $service->track($pmSchedule, $this->checklistId($request), $service->validate($request->all()), $request->user());

        return back()->with('success', "Tracking {$pmSchedule->machine_number}. It is now on the Tracked tab.");
    }

    public function ignore(Request $request, PMSchedule $pmSchedule, PmPendingItemService $service): RedirectResponse
    {
        $this->authorizePm($request, $pmSchedule);

        $service->ignore($pmSchedule, $this->checklistId($request), $request->user());

        return back()->with('success', "Remark on {$pmSchedule->machine_number} ignored. Reopen it from the Closed tab if needed.");
    }

    public function update(Request $request, PmPendingItem $pmPendingItem, PmPendingItemService $service): RedirectResponse
    {
        $this->authorizeItem($request, $pmPendingItem);

        $service->update($pmPendingItem, $service->validate($request->all()), $request->user());

        return back()->with('success', "{$pmPendingItem->machine_number}: status is now {$pmPendingItem->statusLabel()}.");
    }

    public function reopen(Request $request, PmPendingItem $pmPendingItem, PmPendingItemService $service): RedirectResponse
    {
        $this->authorizeItem($request, $pmPendingItem);

        $wasIgnored = $pmPendingItem->status === PmPendingItem::STATUS_IGNORED;
        $service->reopen($pmPendingItem, $request->user());

        return back()->with('success', $wasIgnored
            ? "Remark on {$pmPendingItem->machine_number} is back on the Review tab."
            : "{$pmPendingItem->machine_number} reopened as {$pmPendingItem->statusLabel()}.");
    }

    public function storeKeyword(Request $request): RedirectResponse
    {
        $this->authorizeKeywords($request);

        $request->merge(['keyword' => PmPendingKeyword::normalize((string) $request->input('keyword'))]);
        $keyword = $request->validate([
            'keyword' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[\p{L}\p{N}]+( [\p{L}\p{N}]+)*$/u', Rule::unique('pm_pending_keywords', 'keyword')],
        ], [
            'keyword.regex' => 'Use letters, numbers and single spaces only.',
            'keyword.unique' => 'That keyword is already on the list.',
        ])['keyword'];

        PmPendingKeyword::create(['keyword' => $keyword, 'created_by' => $request->user()->id]);

        return back()->with('success', "Keyword \"{$keyword}\" added. Remarks containing it now show on Review remarks.");
    }

    public function destroyKeyword(Request $request, PmPendingKeyword $pmPendingKeyword): RedirectResponse
    {
        $this->authorizeKeywords($request);

        $pmPendingKeyword->delete();

        return back()->with('success', "Keyword \"{$pmPendingKeyword->keyword}\" removed. Items already tracked stay tracked.");
    }

    private function items($user, array $filters, bool $open)
    {
        $query = PmPendingItem::query()
            ->visibleToUser($user, $filters['area'])
            ->with(['sparepart:id,material_number,description', 'machineChecklist:id,checklist_item', 'pmSchedule:id,actual_date,machine_type,order_number', 'closedByUser:id,name']);

        $open ? $query->open() : $query->closed();

        if ($filters['machine']) {
            $query->where('machine_number', 'like', '%'.$filters['machine'].'%');
        }

        if ($filters['q']) {
            $query->where(fn ($q) => $q->where('description', 'like', '%'.$filters['q'].'%')
                ->orWhere('pr_number', 'like', '%'.$filters['q'].'%'));
        }

        if ($open && $filters['status']) {
            $query->where('status', $filters['status']);
        }

        $dateColumn = $open ? 'created_at' : 'closed_at';

        if ($filters['from']) {
            $query->whereDate($dateColumn, '>=', $filters['from']);
        }

        if ($filters['to']) {
            $query->whereDate($dateColumn, '<=', $filters['to']);
        }

        // Oldest first while open, since age is what needs chasing; newest first once closed.
        $open ? $query->orderBy('created_at')->orderBy('id') : $query->orderByDesc('closed_at')->orderByDesc('id');

        return $query->paginate(PmPendingRemarks::PER_PAGE)->withQueryString();
    }

    private function spareparts(): Collection
    {
        return Sparepart::select('id', 'material_number', 'description', 'location')->orderBy('description')->get();
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return $value;
    }

    private function checklistId(Request $request): ?int
    {
        $id = $request->input('machine_checklist_id');

        return $id === null || $id === '' ? null : (int) $id;
    }

    private function authorizePm(Request $request, PMSchedule $pm): void
    {
        abort_unless(PmPendingItem::canManageArea($request->user(), $pm->area), 403);
        abort_unless(in_array($pm->status, PMSchedule::DONE_STATUSES, true), 404);
    }

    private function authorizeItem(Request $request, PmPendingItem $item): void
    {
        abort_unless(PmPendingItem::canManageArea($request->user(), $item->area), 403);
    }

    private function authorizeKeywords(Request $request): void
    {
        abort_unless($request->user()->isAdmin() || $request->user()->isKoordinator(), 403);
    }
}
