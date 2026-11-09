@extends('layouts.app')
@section('title', 'Notifications')
@section('breadcrumbs')<x-crumb>Notifications</x-crumb>@endsection
@section('content')
    <div class="mx-auto max-w-4xl">
        <x-page-header title="Notification Centre" :subtitle="$unreadCount.' unread'">
            <x-slot:actions>
                @if ($unreadCount > 0)
                    <form method="POST" action="{{ route('notifications.read-all') }}">
                        @csrf
                        <button type="submit" class="ksg-btn-secondary">Mark all as read</button>
                    </form>
                @endif
            </x-slot:actions>
        </x-page-header>

        <nav class="mb-4 flex gap-1" aria-label="Filter notifications">
            @foreach (['all' => 'All', 'unread' => 'Unread', 'read' => 'Read'] as $key => $label)
                <a href="{{ route('notifications', ['filter' => $key]) }}" @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-ksg-green text-white' => $filter === $key, 'bg-white text-neutral-700 ring-1 ring-neutral-200 hover:bg-neutral-50' => $filter !== $key])>{{ $label }}</a>
            @endforeach
        </nav>

        <div class="ksg-card divide-y divide-neutral-100 overflow-hidden">
            @forelse ($notifications as $notification)
                @php $unread = ! $notification->read_at; @endphp
                <article @class(['flex gap-4 px-5 py-4 sm:px-6', 'bg-ksg-lime-50' => $unread])>
                    <span @class([
                        'mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full',
                        'bg-ksg-green ring-4 ring-ksg-lime/40' => $unread,
                        'bg-neutral-200' => ! $unread,
                    ]) aria-hidden="true"></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-ksg-brown">{{ $types[$notification->data['category'] ?? $notification->type] ?? 'Notification' }}</p>
                        <p @class(['mt-0.5 text-sm text-ksg-ink', 'font-semibold' => $unread])>
                            {{ $notification->data['title'] ?? 'Notification' }}
                            @if ($unread)<span class="sr-only">(unread)</span>@endif
                        </p>
                        @if (! empty($notification->data['message']))
                            <p class="mt-0.5 text-sm text-neutral-600">{{ $notification->data['message'] }}</p>
                        @endif
                        <p class="mt-1 text-xs text-neutral-500">
                            Received {{ $notification->created_at->format('j M Y H:i') }} ({{ $notification->created_at->diffForHumans() }})
                            @if ($notification->read_at) · Read {{ $notification->read_at->format('j M Y H:i') }} @endif
                        </p>
                        <div class="mt-2 flex flex-wrap gap-3">
                            @if (! empty($notification->data['url']))
                                <a href="{{ route('notifications.open', $notification->id) }}" class="ksg-link text-sm">View</a>
                            @endif
                            @if ($unread)
                                <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                                    @csrf
                                    <button type="submit" class="ksg-link text-sm !text-neutral-600">Mark as read</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <x-empty title="You're all caught up" message="New notifications will appear here." />
            @endforelse
        </div>
        <div class="mt-6">{{ $notifications->links() }}</div>
    </div>
@endsection
