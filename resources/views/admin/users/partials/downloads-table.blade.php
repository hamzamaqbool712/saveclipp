@if($downloads->isEmpty())
    <div class="admin-empty-state"><i data-lucide="download-cloud"></i><p>No download records for this user.</p></div>
@else
    <table class="admin-table user-history-table">
        <thead><tr><th>Title</th><th>Platform</th><th>Format</th><th>Quality</th><th>Status</th><th>Date</th><th></th></tr></thead>
        <tbody>
            @foreach($downloads as $download)
                <tr>
                    <td><a class="user-download-title" href="{{ route('admin.downloads.show', $download) }}"><i data-lucide="file-video-2"></i><span>{{ $download->title ?: 'Untitled video' }}</span></a></td>
                    <td><span class="inline-flex items-center gap-2"><x-platform-icon :platform="['name' => $download->source_platform, 'domain' => $download->source_platform]" size="sm" />{{ $download->source_platform ?: '—' }}</span></td>
                    <td>{{ strtoupper($download->format ?: '—') }}</td>
                    <td>{{ $download->quality ?: '—' }}</td>
                    <td><span class="admin-status status-{{ $download->status }}">{{ ucfirst($download->status) }}</span></td>
                    <td>{{ $download->created_at?->format('M j, Y H:i') }}</td>
                    <td><a class="admin-table-action" href="{{ route('admin.downloads.show', $download) }}" aria-label="View download"><i data-lucide="eye"></i></a></td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
