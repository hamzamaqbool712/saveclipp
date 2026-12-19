@extends('layouts.admin')

@section('content')
<div class="admin-page-heading">
    <div><p class="admin-eyebrow">Management</p><h1>Downloads</h1><p>Monitor and inspect every recorded processing job.</p></div>
    <a href="{{ route('admin.downloads.export') }}" class="admin-secondary-button">Export CSV <i data-lucide="download"></i></a>
</div>

<article class="admin-card admin-table-card" x-data="bulkSelect(@js($downloads->getCollection()->pluck('id')->values()))">
    <form method="GET" class="admin-filter-bar downloads-filter-bar">
        <label class="admin-search admin-search-light"><i data-lucide="search"></i><input name="q" value="{{ $search }}" placeholder="Search title, URL or user..." aria-label="Search downloads"></label>
        <select name="status" class="admin-select"><option value="">All statuses</option>@foreach(['pending','analyzing','queued','downloading','processing','completed','failed','cancelled','expired'] as $option)<option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>@endforeach</select>
        <button class="admin-secondary-button" type="submit">Filter <i data-lucide="sliders-horizontal"></i></button>
    </form>

    <div class="bulk-toolbar" x-show="selected.length" x-cloak>
        <strong x-text="selected.length + ' selected on this page'"></strong>
        <form method="POST" action="{{ route('admin.downloads.bulk') }}" x-ref="bulkForm">@csrf<input type="hidden" name="action" value=""><button type="button" class="admin-danger-button" @click="submit('delete', $refs.bulkForm)"><i data-lucide="trash-2"></i> Delete selected</button></form>
        <button type="button" class="admin-link-button" @click="selected=[]">Clear selection</button>
    </div>

    <div class="admin-table-wrap downloads-table-wrap">
        <table class="admin-table downloads-table">
            <colgroup><col class="downloads-col-select"><col class="downloads-col-job"><col class="downloads-col-user"><col class="downloads-col-source"><col class="downloads-col-format"><col class="downloads-col-quality"><col class="downloads-col-size"><col class="downloads-col-status"><col class="downloads-col-date"><col class="downloads-col-actions"></colgroup>
            <thead><tr><th><input type="checkbox" aria-label="Select all downloads on this page" :checked="isAllSelected()" :indeterminate="isIndeterminate()" @change="toggleAll($event)"></th><th>Job</th><th>User</th><th>Source</th><th>Format</th><th>Quality</th><th>File size</th><th>Status</th><th>Date</th><th>Actions</th></tr></thead>
            <tbody>
            @forelse($downloads as $download)
                <tr>
                    <td><input type="checkbox" value="{{ $download->id }}" aria-label="Select download {{ $download->id }}" :checked="isSelected({{ $download->id }})" @change="toggle({{ $download->id }})"></td>
                    <td><div class="admin-user-cell download-job-cell"><span class="admin-mini-icon"><i data-lucide="file-video-2"></i></span><span class="download-title-cell"><strong title="{{ $download->title ?: 'Untitled video' }}">{{ $download->title ?: 'Untitled video' }}</strong><small>#{{ $download->id }}</small></span></div></td>
                    <td class="download-user-cell" title="{{ $download->user?->email ?: 'Guest' }}">{{ $download->user?->email ?: 'Guest' }}</td>
                    <td><span class="download-source-cell"><x-platform-icon :platform="['name' => $download->source_platform, 'domain' => $download->source_platform]" size="sm" /><span>{{ $download->source_platform ?: 'Unknown' }}</span></span></td>
                    <td>{{ strtoupper($download->format ?: '—') }}</td><td>{{ $download->quality ?: '—' }}</td><td>{{ $download->file_size ? number_format($download->file_size / 1048576, 2).' MB' : '—' }}</td>
                    <td><span class="admin-status status-{{ $download->status }}">{{ ucfirst($download->status) }}</span></td><td>{{ $download->created_at->format('M d, Y H:i') }}</td>
                    <td><a class="admin-table-action" href="{{ route('admin.downloads.show', $download) }}" aria-label="View download"><i data-lucide="arrow-up-right"></i></a></td>
                </tr>
            @empty
                <tr><td colspan="10"><div class="admin-empty-state"><i data-lucide="download-cloud"></i><p>No download jobs have been recorded.</p></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="admin-pagination">{{ $downloads->links() }}</div>
</article>

@if($errorLogs->isNotEmpty())
    <article class="admin-card download-error-log-summary">
        <div class="admin-card-heading">
            <div><h2><i data-lucide="triangle-alert"></i> Recent failed analysis requests</h2><p>Structured, redacted errors from the public downloader.</p></div>
            <span class="admin-status status-failed">{{ min($failedErrorCount, 5) }}{{ $failedErrorCount > 5 ? ' of '.$failedErrorCount : '' }} recent</span>
        </div>
        <div class="admin-table-wrap">
            <table class="admin-table downloads-error-table">
                <thead><tr><th>Source</th><th>Error code</th><th>Context</th><th>Reason</th><th>Received</th><th>Action</th></tr></thead>
                <tbody>@foreach($errorLogs as $errorLog)<tr><td><span class="download-source-cell"><x-platform-icon :platform="['name' => $errorLog->source_platform, 'domain' => $errorLog->source_platform]" size="sm" /><span>{{ $errorLog->source_platform ?: 'Unknown source' }}</span></span></td><td><code class="download-error-code">{{ $errorLog->error_code }}</code></td><td>{{ ucfirst($errorLog->context) }}</td><td class="download-error-reason-cell" title="{{ $errorLog->message ?: 'Unavailable' }}">{{ $errorLog->message ?: 'Unavailable' }}</td><td>{{ $errorLog->created_at->format('M d, Y H:i') }}</td><td><a class="admin-table-action" href="{{ route('admin.downloads.failed-requests.show', $errorLog) }}" aria-label="View failed request"><i data-lucide="arrow-up-right"></i></a></td></tr>@endforeach</tbody>
            </table>
        </div>
        <div class="download-error-log-footer"><span>Showing the latest 5 failed requests.</span><a href="{{ route('admin.downloads.failed-requests') }}" class="admin-secondary-button">View all failed requests <i data-lucide="arrow-right"></i></a></div>
    </article>
@endif
@endsection
