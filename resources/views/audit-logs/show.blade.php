@extends('layouts.app')

@section('title', 'Audit Log #'.$log->id)

@section('content')
    @php
        $contentMaxWidth = 'max-w-5xl';
        $diff = $log->diff();
        $context = $log->context();
        $who = $log->causer_name ?? ($log->log_name === 'auth' ? ($context['email'] ?? 'Unknown') : 'System');
        $fmt = fn ($value) => \App\Models\AuditLog::formatValue($value);
    @endphp

    <div class="space-y-5">
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('audit-logs.index') }}" class="link text-sm">Back to Audit Log</a>

        <x-ui.page-header :title="$log->eventLabel().($log->subjectLabel() ? ': '.$log->subjectLabel() : '')"
            :description="$who.' on '.$log->created_at->format('d M Y').' at '.$log->created_at->format('H:i:s')" />

        <dl class="card grid gap-x-6 gap-y-3 p-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <dt class="text-xs font-medium text-text-muted">User</dt>
                <dd class="text-text">{{ $who }}{{ $log->causer_role ? ' ('.$log->causer_role.')' : '' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-text-muted">Category</dt>
                <dd class="text-text">{{ $log->categoryLabel() }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-text-muted">Record</dt>
                <dd class="text-text">
                    @if ($subjectUrl)
                        <a href="{{ $subjectUrl }}" class="link">{{ $log->subjectLabel() }}</a>
                    @elseif ($log->subject_type)
                        {{ $log->subjectLabel() }}{{ $log->subject === null ? ' (no longer exists)' : '' }}
                    @else
                        {{ $log->description }}
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-text-muted">IP address</dt>
                <dd class="tabular-nums text-text">{{ $log->ip_address ?? 'Not recorded (scheduled job or console)' }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs font-medium text-text-muted">Request</dt>
                <dd class="break-all text-text">{{ $log->method ? $log->method.' '.$log->url : 'Not recorded' }}</dd>
            </div>
            @if ($log->user_agent)
                <div class="sm:col-span-2 lg:col-span-3">
                    <dt class="text-xs font-medium text-text-muted">Browser</dt>
                    <dd class="break-words text-text-muted">{{ $log->user_agent }}</dd>
                </div>
            @endif
        </dl>

        @if ($diff !== [])
            <section class="space-y-2">
                <h2 class="text-base font-semibold text-text">What changed</h2>
                <x-ui.table>
                    <thead>
                        <tr>
                            <th scope="col">Field</th>
                            @if ($log->event !== 'created')
                                <th scope="col">Before</th>
                            @endif
                            @if ($log->event !== 'deleted')
                                <th scope="col">After</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($diff as $row)
                            <tr>
                                <th scope="row" class="whitespace-nowrap border-b border-border px-4 py-3 text-left font-mono text-xs font-normal text-text-muted">{{ $row['field'] }}</th>
                                @if ($log->event !== 'created')
                                    <td class="break-words text-text-muted">{{ $fmt($row['old']) }}</td>
                                @endif
                                @if ($log->event !== 'deleted')
                                    <td class="break-words font-medium text-text">{{ $fmt($row['new']) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </x-ui.table>
            </section>
        @endif

        @if ($context !== [])
            <section class="space-y-2">
                <h2 class="text-base font-semibold text-text">Details</h2>
                <dl class="card divide-y divide-border text-sm">
                    @foreach ($context as $key => $value)
                        <div class="grid gap-1 p-3 sm:grid-cols-[12rem_1fr] sm:gap-4">
                            <dt class="font-mono text-xs text-text-muted">{{ $key }}</dt>
                            <dd class="min-w-0 text-text">
                                @if ($key === 'counts' && is_array($value))
                                    <ul class="space-y-0.5">
                                        @foreach ($value as $module => $events)
                                            <li>{{ \App\Models\AuditLog::moduleLabel($module) }}: {{ collect($events)->map(fn ($n, $e) => $n.' '.$e)->implode(', ') }}</li>
                                        @endforeach
                                    </ul>
                                @elseif (is_array($value))
                                    <pre class="overflow-x-auto whitespace-pre-wrap break-words font-mono text-xs">{{ json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                @else
                                    <span class="break-words">{{ $fmt($value) }}</span>
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif

        @if ($batch->isNotEmpty())
            <section class="space-y-2">
                <h2 class="text-base font-semibold text-text">Recorded in the same action</h2>
                <p class="text-sm text-text-muted">These entries came from the same click or request.</p>
                @include('audit-logs.partials.mini-list', ['items' => $batch])
            </section>
        @endif

        @if ($history->isNotEmpty())
            <section class="space-y-2">
                <h2 class="text-base font-semibold text-text">Earlier and later changes to {{ $log->subjectLabel() }}</h2>
                @include('audit-logs.partials.mini-list', ['items' => $history])
            </section>
        @endif
    </div>
@endsection
