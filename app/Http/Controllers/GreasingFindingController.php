<?php

namespace App\Http\Controllers;

use App\Models\GreasingFinding;
use App\Models\Group;
use Illuminate\Http\Request;

/**
 * Greasing Findings: every finding recorded on a greasing job (weekly or
 * Greasing Old), to follow up open ones without opening each job. Closing a
 * finding posts to greasings.findings.update.
 */
class GreasingFindingController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        // Missing = the default Open tab; empty = the All tab.
        $status = (string) $request->query('status', 'OPEN');

        $findings = GreasingFinding::query()
            ->whereHas('greasing', fn ($q) => $q->visibleToUser($user))
            ->with(['greasing.group', 'machine'])
            ->when(in_array($status, GreasingFinding::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when($request->filled('group_id'), fn ($q) => $q->whereHas('greasing', fn ($g) => $g->where('group_id', $request->group_id)))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($qq) => $qq
                ->where('finding', 'like', '%'.$request->search.'%')
                ->orWhere('finding_area', 'like', '%'.$request->search.'%')
                ->orWhereHas('machine', fn ($m) => $m->where('machine_number', 'like', '%'.$request->search.'%'))))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $groups = Group::greasingVisibleTo($user)->orderBy('name')->get(['id', 'name']);

        return view('greasing-findings.index', compact('findings', 'groups', 'status'));
    }
}
