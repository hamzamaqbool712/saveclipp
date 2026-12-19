@extends('layouts.admin')
@section('content')
<div class="admin-detail-breadcrumbs"><a href="{{ route('admin.contact-inbox.index') }}"><i data-lucide="inbox"></i> Contact Inbox</a><i data-lucide="chevron-right"></i><span>{{ $message->reference }}</span></div>
<div class="admin-page-heading admin-detail-heading"><div><p class="admin-eyebrow">{{ $message->reference }}</p><h1>{{ $message->subject }}</h1><p>{{ $message->name }} · {{ $message->email }}</p></div><div class="admin-detail-actions"><form method="POST" action="{{ route('admin.contact-inbox.update', $message) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="{{ $message->is_starred ? 'unstar' : 'star' }}"><button class="admin-secondary-button" type="submit"><i data-lucide="star"></i> {{ $message->is_starred ? 'Unstar' : 'Star' }}</button></form><a class="admin-secondary-button" href="{{ route('admin.contact-inbox.index') }}">Back to inbox</a></div></div>
<div class="contact-detail-layout">
    <div class="contact-conversation">
        <article class="admin-card contact-message-card"><div class="contact-message-meta"><div class="contact-customer"><span class="admin-avatar">{{ strtoupper(substr($message->name, 0, 1)) }}</span><span><strong>{{ $message->name }}</strong><small>{{ $message->email }} · {{ $message->email_verified_at ? 'Email verified' : 'Unverified' }}</small></span></div><time>{{ $message->created_at->format('M j, Y · H:i') }}</time></div><div class="contact-original-message">{!! nl2br(e($message->message)) !!}</div><div class="contact-security-indicators"><span><i data-lucide="shield-check"></i> {{ $message->email_verified_at ? 'Verified submission' : 'Unverified' }}</span>@if($message->security_flags)<span><i data-lucide="flag"></i> {{ implode(', ', $message->security_flags) }}</span>@endif<span><i data-lucide="hash"></i> {{ $message->reference }}</span></div></article>
        @foreach($message->replies as $reply)<article class="admin-card contact-reply-card"><div class="contact-message-meta"><div><strong>{{ $reply->direction === 'internal' ? 'Internal note' : ($reply->author?->name ?: ($siteBranding['name'] ?? 'VidDownloader').' Support') }}</strong><small>{{ ucfirst($reply->status) }}</small></div><time>{{ $reply->created_at->format('M j, Y · H:i') }}</time></div><div class="contact-reply-body">{!! $reply->body_html !!}</div></article>@endforeach
        @if(auth('admin')->user()?->hasAdminPermission('contact.reply'))
            <article class="admin-card contact-composer-card">
                <div class="admin-card-heading"><div><h2><i data-lucide="reply"></i> Reply to this message</h2><p>Send a sanitized email reply to {{ $message->email }}.</p></div></div>
                <form id="contact-reply-form" method="POST" action="{{ route('admin.contact-inbox.reply', $message) }}" class="contact-reply-form">
                    @csrf
                    <label class="admin-field"><span>Subject</span><input name="subject" value="{{ old('subject', 'Re: '.$message->subject) }}" maxlength="180" required></label>
                    <div class="contact-rich-field"><span class="admin-label">Message</span><div class="contact-toolbar" role="toolbar" aria-label="Reply formatting"><button type="button" data-contact-command="bold" aria-label="Bold"><strong>B</strong></button><button type="button" data-contact-command="italic" aria-label="Italic"><em>I</em></button><button type="button" data-contact-command="insertUnorderedList" aria-label="Bullet list">•</button><button type="button" data-contact-command="createLink" aria-label="Add link"><i data-lucide="link"></i></button></div><div class="contact-editor" contenteditable="true" data-placeholder="Write your reply…">{{ old('body_html') }}</div><textarea name="body_html" id="contact-body-html" hidden required>{{ old('body_html') }}</textarea></div>
                    <div class="contact-composer-actions"><label class="admin-toggle"><input type="checkbox" name="send_and_resolve" value="1"><span></span><b>Send and resolve</b></label><button class="admin-primary-button" type="submit"><i data-lucide="send"></i> Send reply</button></div>
                </form>
            </article>
        @endif
    </div>
    <aside class="contact-detail-sidebar"><article class="admin-card contact-sidebar-card"><div class="admin-card-heading"><div><h2><i data-lucide="sliders-horizontal"></i> Manage</h2></div></div><form method="POST" action="{{ route('admin.contact-inbox.update', $message) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="read"><label class="admin-field"><span>Assigned staff</span><select class="admin-select" name="assigned_to"><option value="">Unassigned</option>@foreach($staff as $member)<option value="{{ $member->id }}" @selected($message->assigned_to === $member->id)>{{ $member->name }}</option>@endforeach</select></label><label class="admin-field"><span>Priority</span><select class="admin-select" name="priority"><option value="low" @selected($message->priority === 'low')>Low</option><option value="normal" @selected($message->priority === 'normal')>Normal</option><option value="high" @selected($message->priority === 'high')>High</option><option value="urgent" @selected($message->priority === 'urgent')>Urgent</option></select></label><button class="admin-secondary-button w-full justify-center" type="submit">Save assignment</button></form><div class="contact-action-list">@foreach([['resolve','check-circle-2','Resolve'],['reopen','rotate-ccw','Reopen'],['spam','shield-alert','Mark as spam'],['block_email','user-round-x','Block email'],['block_domain','globe-2','Block domain'],['archive','archive','Archive'],['trash','trash-2','Move to trash']] as [$action, $icon, $label])<form method="POST" action="{{ route('admin.contact-inbox.update', $message) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="{{ $action }}"><button type="submit"><i data-lucide="{{ $icon }}"></i>{{ $label }}</button></form>@endforeach</div></article><article class="admin-card contact-sidebar-card"><dl class="contact-meta-list"><div><dt>Status</dt><dd>{{ ucfirst($message->status) }}</dd></div><div><dt>Received</dt><dd>{{ $message->created_at->format('M j, Y H:i') }}</dd></div><div><dt>IP address</dt><dd>{{ $message->ip_address ?: 'Not recorded' }}</dd></div><div><dt>Reference</dt><dd>{{ $message->reference }}</dd></div></dl></article></aside>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('contact-reply-form');
    const editor = form?.querySelector('.contact-editor');
    const source = document.getElementById('contact-body-html');
    if (!form || !editor || !source) return;
    form.querySelectorAll('[data-contact-command]').forEach((button) => button.addEventListener('click', () => {
        const command = button.dataset.contactCommand;
        if (command === 'createLink') {
            const url = window.prompt('Link URL');
            if (url) document.execCommand(command, false, url);
        } else {
            document.execCommand(command, false);
        }
        editor.focus();
    }));
    form.addEventListener('submit', () => { source.value = editor.innerHTML.trim(); });
});
</script>
@endpush
