@extends('layouts.admin')

@section('content')
<div class="admin-page-heading"><div><p class="admin-eyebrow">Failed requests / #{{ $errorLog->id }}</p><h1>Request details</h1><p>Sanitized diagnostics for this failed media request.</p></div><a href="{{ route('admin.downloads.failed-requests') }}" class="admin-secondary-button"><i data-lucide="arrow-left"></i> Back to failed requests</a></div>
<article class="admin-card failed-request-detail">
    <div class="admin-card-heading"><div><h2>{{ $errorLog->source_platform ?: 'Unknown source' }}</h2><p>{{ $errorLog->created_at->format('M j, Y H:i:s') }} · {{ ucfirst($errorLog->context) }}</p></div><code class="download-error-code">{{ $errorLog->error_code }}</code></div>
    <dl class="failed-request-meta"><div><dt>Sanitized source URL</dt><dd class="break-all">{{ $errorLog->url ?: 'Unavailable' }}</dd></div><div><dt>User</dt><dd>{{ $errorLog->user?->email ?: 'Guest' }}</dd></div><div><dt>Failure reason</dt><dd>{{ $errorLog->message ?: 'Unavailable' }}</dd></div><div><dt>Retry policy</dt><dd>{{ data_get($errorLog->metadata, 'retryable') ? 'Recoverable' : 'Manual investigation required' }}</dd></div></dl>
    @if($metadata)<div class="failed-request-diagnostics"><h3>Sanitized diagnostics</h3><pre>{{ json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></div>@endif
    @if(data_get($errorLog->metadata, 'retryable'))<form method="POST" action="{{ route('admin.downloads.failed-requests.retry', $errorLog) }}" onsubmit="return confirm('Retry this recoverable request?')">@csrf<button class="admin-primary-button" type="submit"><i data-lucide="rotate-ccw"></i> Retry request</button></form>@endif
</article>
@endsection
