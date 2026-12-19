<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\ContactBlock;
use App\Models\ContactMessage;
use App\Models\ContactReply;
use App\Models\User;
use App\Services\EmailTemplateSanitizer;
use App\Services\EmailTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ContactInboxController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $search = Str::limit(trim($request->string('q')->toString()), 100, '');
        $sort = ['created_at', 'name', 'priority', 'status'];
        $sortBy = in_array($request->string('sort')->toString(), $sort, true) ? $request->string('sort')->toString() : 'created_at';
        $messages = ContactMessage::query()->with('assignee:id,name')->when($status === 'inbox', fn ($query) => $query->whereNotIn('status', ['spam', 'archived', 'trash']))->when($status === 'unread', fn ($query) => $query->whereNull('read_at'))->when($status === 'starred', fn ($query) => $query->where('is_starred', true))->when(in_array($status, ['new', 'open', 'pending', 'replied', 'resolved', 'spam', 'archived', 'trash'], true), fn ($query) => $query->where('status', $status))->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->orWhere('subject', 'like', "%{$search}%")->orWhere('reference', 'like', "%{$search}%")))->orderBy($sortBy, $request->string('direction')->toString() === 'asc' ? 'asc' : 'desc')->paginate(20)->withQueryString();

        return view('admin.contact-inbox.index', ['messages' => $messages, 'status' => $status ?: 'inbox', 'search' => $search, 'stats' => $this->stats()]);
    }

    public function show(ContactMessage $message): View
    {
        $message->update(['read_at' => $message->read_at ?: now(), 'status' => $message->status === 'new' ? 'open' : $message->status]);

        return view('admin.contact-inbox.show', ['message' => $message->load(['replies.author:id,name', 'assignee:id,name']), 'staff' => User::query()->where('is_admin', true)->whereIn('status', ['active', 'pending'])->orderBy('name')->get(['id', 'name'])]);
    }

    public function update(Request $request, ContactMessage $message): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:read,unread,star,unstar,spam,unspam,resolve,reopen,archive,trash,restore,block_email,block_domain'], 'priority' => ['nullable', 'in:low,normal,high,urgent'], 'assigned_to' => ['nullable', 'exists:users,id']]);
        if (in_array($data['action'], ['block_email', 'block_domain'], true)) {
            $value = $data['action'] === 'block_email' ? $message->email : Str::after($message->email, '@');
            ContactBlock::updateOrCreate(['type' => $data['action'] === 'block_email' ? 'email' : 'domain', 'value' => $value], ['is_active' => true, 'created_by' => auth('admin')->id()]);
            $message->update(['status' => 'spam', 'spam_at' => now()]);
            $this->audit('contact.'.$data['action'], $message, ['value' => $value]);

            return back()->with('notice', 'The contact address has been blocked.');
        }
        $updates = match ($data['action']) {
            'read' => ['read_at' => $message->read_at ?: now()],
            'unread' => ['read_at' => null],
            'star' => ['is_starred' => true],
            'unstar' => ['is_starred' => false],
            'spam' => ['status' => 'spam', 'spam_at' => now()],
            'unspam' => ['status' => 'open', 'spam_at' => null],
            'resolve' => ['status' => 'resolved', 'resolved_at' => now()],
            'reopen' => ['status' => 'open', 'resolved_at' => null, 'trashed_at' => null, 'archived_at' => null],
            'archive' => ['status' => 'archived', 'archived_at' => now()],
            'trash' => ['status' => 'trash', 'trashed_at' => now()],
            'restore' => ['status' => 'open', 'trashed_at' => null, 'archived_at' => null],
        };
        if ($request->filled('priority')) {
            $updates['priority'] = $data['priority'];
        }
        if ($request->has('assigned_to')) {
            $updates['assigned_to'] = $data['assigned_to'];
        }
        $message->update($updates);
        $this->audit('contact.'.$data['action'], $message);

        return back()->with('notice', 'Contact message updated.');
    }

    public function reply(Request $request, ContactMessage $message, EmailTemplateService $emails, EmailTemplateSanitizer $sanitizer): RedirectResponse
    {
        $data = $request->validate(['subject' => ['required', 'string', 'max:180'], 'body_html' => ['required', 'string', 'max:30000'], 'send_and_resolve' => ['sometimes', 'boolean']]);
        $body = $sanitizer->sanitize($data['body_html']);
        $reply = ContactReply::create(['contact_message_id' => $message->id, 'user_id' => auth('admin')->id(), 'direction' => 'outbound', 'status' => 'queued', 'subject' => $data['subject'], 'body_html' => $body, 'body_text' => trim(strip_tags($body)), 'in_reply_to' => $message->thread_message_id, 'references_header' => $message->thread_references]);
        $log = $emails->queue('contact_support_reply', $message->email, ['user_name' => $message->name, 'user_email' => $message->email, 'enquiry_reference' => $message->reference, 'subject' => $data['subject'], 'reply_html' => $body], 'Support · reply');
        $reply->update(['email_log_id' => $log?->id, 'status' => $log ? 'queued' : 'failed', 'failure_reason' => $log ? null : 'Email delivery is not configured.']);
        $message->update(['status' => $request->boolean('send_and_resolve') ? 'resolved' : 'replied', 'resolved_at' => $request->boolean('send_and_resolve') ? now() : null]);
        $this->audit('contact.reply', $message, ['reply_id' => $reply->id]);

        if (! $log) {
            return back()->withErrors(['reply' => 'Reply could not be queued. Check Email System settings.']);
        }

        return back()->with('notice', 'Reply queued for delivery.');
    }

    /** @return array<string, int> */
    private function stats(): array
    {
        return ['total' => ContactMessage::count(), 'unread' => ContactMessage::whereNull('read_at')->count(), 'pending' => ContactMessage::whereIn('status', ['new', 'open', 'pending'])->count(), 'replied' => ContactMessage::where('status', 'replied')->count(), 'resolved' => ContactMessage::where('status', 'resolved')->count(), 'spam' => ContactMessage::where('status', 'spam')->count()];
    }

    /** @param array<string, mixed> $metadata */
    private function audit(string $action, ContactMessage $message, array $metadata = []): void
    {
        AdminActivityLog::create(['admin_user_id' => auth('admin')->id(), 'action' => $action, 'target_type' => ContactMessage::class, 'target_id' => $message->id, 'ip_address' => request()->ip(), 'metadata' => $metadata]);
    }
}
