<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use App\Models\User;
use App\Services\Owner\OwnerPortal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner ↔ their agent (and the agency) message threads. One thread per
 * person managing the owner's properties, created on first visit.
 */
class MessagesController extends Controller
{
    public function index(Request $request, OwnerPortal $portal): Response
    {
        $user = $request->user();

        // A thread with each agent on the owner's listings, else the agency admin.
        $contacts = Listing::whereIn('managed_landlord_id', $portal->ownerIds($user))->pluck('agent_id')->filter()->unique();
        if ($contacts->isEmpty()) {
            $contacts = Agency::whereIn('id', $portal->owners($user)->pluck('agency_id'))->pluck('user_id');
        }
        foreach ($contacts as $contactId) {
            if ((int) $contactId === (int) $user->id) {
                continue;
            }
            $exists = Conversation::where('type', 'owner_agent')->whereJsonContains('participants', $user->id)
                ->whereJsonContains('participants', (int) $contactId)->exists();
            if (! $exists) {
                Conversation::create(['type' => 'owner_agent', 'participants' => [(int) $contactId, $user->id]]);
            }
        }

        $conversations = Conversation::whereJsonContains('participants', $user->id)->with(['messages' => fn ($q) => $q->latest()->take(1)])
            ->orderByDesc('updated_at')->get();
        $people = User::whereIn('id', $conversations->flatMap(fn ($c) => $c->participants)->unique())->get(['id', 'name', 'role'])->keyBy('id');
        $title = function (Conversation $c) use ($people, $user) {
            $other = $people->get(collect($c->participants)->first(fn ($id) => (int) $id !== (int) $user->id));

            return [$other?->name ?? 'Conversation', $other?->role?->label()];
        };

        $activeId = $request->integer('conversation_id') ?: $conversations->first()?->id;
        $active = $activeId ? $conversations->firstWhere('id', $activeId) : null;
        $messages = [];
        if ($active) {
            Message::where('conversation_id', $active->id)->where('sender_id', '!=', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
            $messages = Message::where('conversation_id', $active->id)->with('sender:id,name')->orderBy('created_at')->get()
                ->map(fn (Message $m) => ['id' => $m->id, 'body' => $m->body, 'sender' => $m->sender?->name, 'mine' => (int) $m->sender_id === (int) $user->id,
                    'at' => $m->created_at?->format('d M H:i')])->values();
        }

        return Inertia::render('Owner/Messages', [
            'conversations' => $conversations->map(function (Conversation $c) use ($title, $user) {
                [$name, $role] = $title($c);

                return ['id' => $c->id, 'title' => $name, 'subtitle' => $role, 'preview' => $c->messages->first()?->body,
                    'unread' => Message::where('conversation_id', $c->id)->where('sender_id', '!=', $user->id)->whereNull('read_at')->count()];
            })->values(),
            'active'   => $active ? ['id' => $active->id, 'title' => $title($active)[0], 'subtitle' => $title($active)[1]] : null,
            'messages' => $messages,
        ]);
    }

    public function store(Request $request, Conversation $conversation): RedirectResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->id, array_map('intval', (array) $conversation->participants), true), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        Message::create(['conversation_id' => $conversation->id, 'sender_id' => $user->id, 'body' => $data['body']]);
        $conversation->touch();

        return back();
    }
}
