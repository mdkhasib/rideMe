@extends('layouts.site')
@section('title', 'Contact')
@section('content')
    @include('pages.partials.page-header', ['eyebrow' => 'Contact', 'title' => 'Talk to the RideMe team', 'lead' => 'Questions about riding, driving, running a fleet or partnering with us — send a message and we will call you back.'])

    <section class="section">
        <div class="container-page grid gap-12 lg:grid-cols-[1fr_1.5fr]">
            <div class="space-y-5">
                @foreach ([
                    ['users', 'Passengers', 'Help with bookings, plans, refunds and your wallet.'],
                    ['car', 'Drivers and owners', 'Registration, verification, routes, payouts and rentals.'],
                    ['bolt', 'Business and partnerships', 'Office commute programmes, fleet onboarding and media.'],
                ] as [$icon, $title, $text])
                    <div class="card flex gap-4">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700"><x-svg :name="$icon" /></span>
                        <div><h2 class="font-semibold">{{ $title }}</h2><p class="mt-1 text-sm text-slate-600">{{ $text }}</p></div>
                    </div>
                @endforeach
                <div class="rounded-2xl bg-slate-900 p-6 text-sm text-slate-300">
                    <h2 class="font-semibold text-white">In an emergency during a trip</h2>
                    <p class="mt-2">Use the red emergency button in your dashboard. It alerts our support team and your emergency contact with your location.</p>
                </div>
            </div>

            <div class="card sm:p-8">
                <h2 class="text-xl font-semibold">Send us a message</h2>
                <div class="mt-5"><x-flash /></div>
                <form method="POST" action="{{ route('contact.send') }}" class="space-y-5">
                    @csrf
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="name" class="label">Your name</label>
                            <input id="name" name="name" value="{{ old('name', auth()->user()?->name) }}" class="input" required>
                        </div>
                        <div>
                            <label for="phone" class="label">Mobile number</label>
                            <input id="phone" name="phone" type="tel" value="{{ old('phone', auth()->user()?->phone) }}" class="input" required>
                        </div>
                    </div>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="email" class="label">Email <span class="font-normal text-slate-400">(optional)</span></label>
                            <input id="email" name="email" type="email" value="{{ old('email') }}" class="input">
                        </div>
                        <div>
                            <label for="topic" class="label">I am asking as</label>
                            <select id="topic" name="topic" class="input" required>
                                @foreach ($topics as $topic)
                                    <option value="{{ $topic }}" @selected(old('topic') === $topic)>{{ ucfirst($topic) }}{{ in_array($topic, ['general', 'partnership']) ? '' : ($topic === 'fleet' || $topic === 'rental' ? ' owner' : '') }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="message" class="label">Message</label>
                        <textarea id="message" name="message" rows="5" class="input" required minlength="10">{{ old('message') }}</textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-lg">Send message</button>
                </form>
            </div>
        </div>
    </section>
@endsection
