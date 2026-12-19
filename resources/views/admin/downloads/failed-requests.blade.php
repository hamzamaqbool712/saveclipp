@extends('layouts.admin')

@section('content')
<div class="admin-page-heading">
    <div><p class="admin-eyebrow">Downloads / Diagnostics</p><h1>Failed Requests</h1><p>Monitor, investigate and manage unsuccessful media analysis and download requests.</p></div>
    <div class="admin-heading-actions"><a href="{{ route('admin.downloads.index') }}" class="admin-secondary-button"><i data-lucide="arrow-left"></i> Downloads</a><a href="{{ route('admin.downloads.failed-requests.export') }}" class="admin-secondary-button">Export CSV <i data-lucide="download"></i></a></div>
</div>
<div class="admin-stat-grid failed-request-stat-grid">
    @foreach([['Total failed requests',$stats['total'],'triangle-alert'],['Today',$stats['today'],'calendar-x'],['Network errors',$stats['network'],'wifi-off'],['Restricted content',$stats['restricted'],'lock-keyhole'],['Unsupported sources',$stats['unsupported'],'ban']] as [$label,$value,$icon])
        <article class="admin-stat-card"><i data-lucide="{{ $icon }}"></i><span>{{ $label }}</span><strong>{{ number_format($value) }}</strong></article>
    @endforeach
</div>
<article class="admin-card admin-table-card">
    <form method="GET" class="admin-filter-bar downloads-filter-bar">
        <label class="admin-search admin-search-light"><i data-lucide="search"></i><input name="q" value="{{ $search }}" placeholder="Search source, code or reason..." aria-label="Search failed requests"></label>
        <select name="platform" class="admin-select"><option value="">All platforms</option>@foreach($platforms as $option)<option value="{{ $option }}" @selected($platform === $option)>{{ $option }}</option>@endforeach</select>
        <select name="error_code" class="admin-select"><option value="">All error codes</option>@foreach($errorCodes as $option)<option value="{{ $option }}" @selected($errorCode === $option)>{{ $option }}</option>@endforeach</select>
        <button class="admin-secondary-button" type="submit">Filter <i data-lucide="sliders-horizontal"></i></button>
    </form>
    <div class="admin-table-wrap">
        <table class="admin-table failed-requests-table"><thead><tr><th>Request</th><th>Source</th><th>User</th><th>Error</th><th>Context</th><th>Reason</th><th>Received</th><th>Action</th></tr></thead><tbody>
        @forelse($failedRequests as $error)
            <tr><td>#{{ $error->id }}</td><td><span class="download-source-cell"><x-platform-icon :platform="['name' => $error->source_platform, 'domain' => $error->source_platform]" size="sm" /><span>{{ $error->source_platform ?: 'Unknown' }}</span></span><small class="failed-request-url" title="{{ $error->url }}">{{ $error->url ?: '—' }}</small></td><td>{{ $error->user?->email ?: 'Guest' }}</td><td><code class="download-error-code">{{ $error->error_code }}</code></td><td>{{ ucfirst($error->context) }}</td><td class="download-error-reason-cell" title="{{ $error->message }}">{{ $error->message ?: 'Unavailable' }}</td><td>{{ $error->created_at->format('M j, Y H:i') }}</td><td><a class="admin-table-action" href="{{ route('admin.downloads.failed-requests.show', $error) }}" aria-label="View request details"><i data-lucide="arrow-up-right"></i></a></td></tr>
        @empty
            <tr><td colspan="8"><div class="admin-empty-state"><i data-lucide="circle-check"></i><p>No failed requests match these filters.</p></div></td></tr>
        @endforelse
        </tbody></table>
    </div>
    <div class="admin-pagination">{{ $failedRequests->links() }}</div>
</article>
@endsection
