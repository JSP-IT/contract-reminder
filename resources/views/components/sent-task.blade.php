@props(['task', 'withDeadline' => false])
@php
    use App\Support\Format;
    $label = __('tasks.sent', ['app' => $task->appName(), 'title' => $task->task_title]);
    $statusText = match ($task->task_status) {
        'done' => $task->task_done_at ? __('tasks.status.done_on', ['date' => Format::date($task->task_done_at->setTimezone(config('app.timezone')))]) : __('tasks.status.done'),
        'cancelled' => __('tasks.status.cancelled'),
        'open' => __('tasks.status.open'),
        default => null,
    };
    $statusClass = match ($task->task_status) {
        'done' => 'bg-emerald-50 text-emerald-800 ring-emerald-200',
        'cancelled' => 'bg-amber-50 text-amber-900 ring-amber-200',
        default => 'bg-slate-100 text-slate-800 ring-slate-300',
    };
@endphp
<li class="text-sm" data-sent-task="{{ $task->app }}">
    @if ($withDeadline)
        <span class="font-medium">{{ $task->deadline_type->label() }} <time datetime="{{ Format::iso($task->deadline_on) }}">{{ Format::date($task->deadline_on) }}</time>:</span>
    @endif
    @if ($task->task_url)
        <a href="{{ $task->task_url }}" target="_blank" rel="noopener noreferrer">{{ $label }} <span class="sr-only">{{ __('app.opens_new_tab') }}</span><span aria-hidden="true">↗</span></a>
    @else
        <span>{{ $label }}</span>
    @endif
    @if ($statusText !== null)
        <span class="badge {{ $statusClass }}" data-task-status="{{ $task->task_status }}"><span aria-hidden="true">{{ match ($task->task_status) { 'done' => '✓', 'cancelled' => '×', default => '○' } }}</span> {{ $statusText }}</span>
    @endif
    <span class="block text-xs text-slate-600">{{ $task->sender ? __('tasks.sent_meta', ['date' => Format::date($task->sent_at->setTimezone(config('app.timezone'))), 'name' => $task->sender->name]) : __('tasks.sent_meta_date', ['date' => Format::date($task->sent_at->setTimezone(config('app.timezone')))]) }}</span>
</li>
