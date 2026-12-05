<x-layouts.app :title="$title.' · Chat'" wide>
    <div
        x-data="chatRoom({
            userId: @js(auth()->id()),
            schoolId: @js($currentSchool->id),
            messages: @js($messages),
            hasOlder: @js($hasOlder),
            rail: @js($rail),
            people: @js($people),
            emojis: @js($emojis),
            canPost: @js($isMember),
            urls: {
                messages: @js(route('school.chat.messages', $conversation)),
                store: @js(route('school.chat.messages.store', $conversation)),
                search: @js(route('school.chat.search')),
                thread: @js(route('school.chat.messages.thread', '__MESSAGE__')),
                react: @js(route('school.chat.messages.react', '__MESSAGE__')),
                update: @js(route('school.chat.messages.update', '__MESSAGE__')),
                destroy: @js(route('school.chat.messages.destroy', '__MESSAGE__')),
            },
        })"
        class="relative flex h-[calc(100dvh-9.5rem-var(--tabbar-h,0px))] min-h-[30rem] overflow-hidden rounded-3xl border border-line bg-white"
    >
        {{-- Conversations --}}
        <aside class="w-full flex-none flex-col border-r border-line bg-surface md:flex md:w-72" :class="railOpen ? 'flex' : 'hidden'" aria-label="Conversations">
            <div class="relative border-b border-line p-3">
                <input type="search" class="field py-2" placeholder="Search messages…" x-model="search.q" x-on:input="runSearch()" x-on:focus="search.open = search.results.length > 0" aria-label="Search messages">
                <div x-show="search.open && search.results.length" x-on:click.outside="search.open = false" x-cloak class="absolute inset-x-3 top-full z-30 mt-1 max-h-96 overflow-y-auto rounded-xl border border-line bg-white shadow-panel">
                    <template x-for="result in search.results" :key="result.url">
                        <a :href="result.url" class="block border-b border-line px-3 py-2 last:border-b-0 hover:bg-canvas">
                            <span class="block text-xs text-muted"><span x-text="result.conversation"></span> · <span x-text="result.user"></span> · <span x-text="result.when"></span></span>
                            <span class="block text-sm" x-text="result.excerpt"></span>
                        </a>
                    </template>
                </div>
            </div>
            <nav class="flex-1 overflow-y-auto p-2">
                <div class="flex items-center justify-between px-2 pt-1 pb-1.5 text-[11px] font-semibold tracking-[0.12em] text-muted uppercase">
                    Channels
                    <button type="button" class="grid size-6 place-items-center rounded-md hover:bg-chip hover:text-ink" x-on:click="$dispatch('open-drawer', 'new-channel')" aria-label="New channel"><x-lucide-plus class="size-4" aria-hidden="true" /></button>
                </div>
                <template x-for="item in rail.channels" :key="item.ulid">
                    <a :href="item.url" class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-[15px]" :class="item.active ? 'bg-brand-50 font-semibold text-brand-600' : (item.unread ? 'font-semibold text-ink hover:bg-chip' : 'text-muted hover:bg-chip hover:text-ink')">
                        <x-lucide-hash class="size-4 flex-none" aria-hidden="true" x-show="! item.private" />
                        <x-lucide-lock class="size-4 flex-none" aria-hidden="true" x-show="item.private" />
                        <span class="min-w-0 flex-1 truncate" x-text="item.title.replace(/^#/, '')"></span>
                        <span x-show="item.unread" class="rounded-full bg-brand-600 px-1.5 text-[11px] leading-5 font-bold text-white" x-text="item.unread"></span>
                    </a>
                </template>
                <template x-if="rail.browse.length">
                    <div class="mt-1">
                        <div class="px-2 pt-2 pb-1 text-xs text-muted">Other channels</div>
                        <template x-for="item in rail.browse" :key="item.ulid">
                            <a :href="item.url" class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm text-muted hover:bg-chip hover:text-ink"><x-lucide-hash class="size-4" aria-hidden="true" /><span class="truncate" x-text="item.title.replace(/^#/, '')"></span></a>
                        </template>
                    </div>
                </template>

                <div class="mt-4 flex items-center justify-between px-2 pt-1 pb-1.5 text-[11px] font-semibold tracking-[0.12em] text-muted uppercase">
                    Direct messages
                    <button type="button" class="grid size-6 place-items-center rounded-md hover:bg-chip hover:text-ink" x-on:click="$dispatch('open-drawer', 'new-direct')" aria-label="New message"><x-lucide-plus class="size-4" aria-hidden="true" /></button>
                </div>
                <template x-for="item in rail.directs" :key="item.ulid">
                    <a :href="item.url" class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-[15px]" :class="item.active ? 'bg-brand-50 font-semibold text-brand-600' : (item.unread ? 'font-semibold text-ink hover:bg-chip' : 'text-muted hover:bg-chip hover:text-ink')">
                        <span class="grid size-6 flex-none place-items-center rounded-md bg-chip text-[10px] font-bold" x-text="item.initials"></span>
                        <span class="min-w-0 flex-1 truncate" x-text="item.title"></span>
                        <span x-show="item.unread" class="rounded-full bg-brand-600 px-1.5 text-[11px] leading-5 font-bold text-white" x-text="item.unread"></span>
                    </a>
                </template>
                <p x-show="! rail.directs.length" class="m-0 px-2 py-1 text-sm text-muted">No direct messages yet.</p>
            </nav>
        </aside>

        {{-- Conversation --}}
        <section class="min-w-0 flex-1 flex-col md:flex" :class="railOpen ? 'hidden' : 'flex'">
            <header class="flex items-center gap-3 border-b border-line px-4 py-3">
                <button type="button" class="relative grid size-9 place-items-center rounded-lg text-muted hover:bg-chip md:hidden" x-on:click="railOpen = true" aria-label="All conversations">
                    <x-lucide-arrow-left class="size-5" aria-hidden="true" />
                    <span x-show="unreadElsewhere" class="absolute -top-0.5 -right-0.5 size-2.5 rounded-full bg-brand-600"></span>
                </button>
                <div class="min-w-0 flex-1">
                    <h1 class="m-0 truncate text-lg font-bold tracking-[-0.02em]">{{ $title }}</h1>
                    <p class="m-0 truncate text-sm text-muted">{{ $conversation->topic ?: ($conversation->isDirect() ? 'Direct message' : $members->count().' '.str('member')->plural($members->count())) }}</p>
                </div>
                @if (! $conversation->isDirect() && ! $conversation->is_default && $isMember)
                    <form method="POST" action="{{ route('school.chat.leave', $conversation) }}">
                        @csrf
                        <x-button size="sm" variant="ghost" icon="log-out">Leave</x-button>
                    </form>
                @endif
            </header>

            <div x-ref="list" x-on:scroll.passive="onScroll()" class="flex-1 overflow-y-auto px-3 py-4" aria-live="polite">
                <p x-show="loadingOlder" class="m-0 py-2 text-center text-sm text-muted">Loading earlier messages…</p>
                <template x-if="! messages.length">
                    <div class="py-16 text-center text-muted">
                        <p class="m-0 text-lg font-semibold text-ink">No messages yet</p>
                        <p class="m-0 mt-1 text-sm">Say hello to {{ $title }}.</p>
                    </div>
                </template>
                <template x-for="(m, index) in messages" :key="m.id">
                    <div>
                        <div x-show="startsDay(index)" class="my-3 flex items-center gap-3 text-xs font-semibold text-muted"><span class="h-px flex-1 bg-line"></span><span x-text="m.day"></span><span class="h-px flex-1 bg-line"></span></div>
                        @include('school.chat._message', ['grouped' => 'startsGroup(index)'])
                    </div>
                </template>
            </div>

            @if ($isMember)
                <div class="border-t border-line p-3">
                    <div x-show="error" x-cloak class="mb-2 rounded-xl bg-danger-50 px-3 py-2 text-sm font-medium text-danger" role="alert" x-text="error"></div>
                    <div x-show="files.length" x-cloak class="mb-2 flex flex-wrap gap-2">
                        <template x-for="(file, index) in files" :key="index">
                            <span class="flex items-center gap-1.5 rounded-lg bg-chip px-2 py-1 text-xs"><span class="max-w-[10rem] truncate" x-text="file.name"></span><button type="button" x-on:click="files.splice(index, 1)" aria-label="Remove file"><x-lucide-x class="size-3.5" aria-hidden="true" /></button></span>
                        </template>
                    </div>
                    <div class="relative flex items-end gap-2" x-on:dragover.prevent x-on:drop.prevent="addFiles($event.dataTransfer.files)">
                        @include('school.chat._mentions', ['target' => 'draft'])
                        <label class="grid size-10 flex-none cursor-pointer place-items-center rounded-xl text-muted hover:bg-chip hover:text-ink" title="Attach files or photos">
                            <x-lucide-paperclip class="size-5" aria-hidden="true" />
                            <input type="file" multiple class="sr-only" x-on:change="addFiles($event.target.files); $event.target.value = ''">
                        </label>
                        <textarea x-ref="composer" rows="1" class="field max-h-40 min-h-10 resize-none py-2" placeholder="Message {{ $title }}" x-model="draft" x-on:input="onInput($event); $el.style.height = 'auto'; $el.style.height = $el.scrollHeight + 'px'" x-on:keydown="onKeydown($event)" x-on:paste="onPaste($event)" aria-label="Message"></textarea>
                        <x-button variant="brand" icon="send-horizontal" type="button" x-on:click="send()" x-bind:disabled="sending" aria-label="Send" />
                    </div>
                    <p class="m-0 mt-1.5 hidden text-xs text-muted sm:block">Enter to send · Shift+Enter for a new line · @ to mention · **bold** _italic_ `code`</p>
                </div>
            @else
                <div class="flex items-center justify-between gap-3 border-t border-line bg-canvas px-4 py-3">
                    <p class="m-0 text-sm text-muted">You are reading {{ $title }}. Join to post.</p>
                    <form method="POST" action="{{ route('school.chat.join', $conversation) }}">@csrf<x-button variant="brand" size="sm" icon="log-in">Join</x-button></form>
                </div>
            @endif
        </section>

        {{-- Thread --}}
        <aside x-show="thread.open" x-cloak class="absolute inset-0 z-30 flex flex-col bg-white lg:static lg:w-96 lg:flex-none lg:border-l lg:border-line" aria-label="Thread">
            <header class="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
                <h2 class="m-0 text-base font-semibold">Thread</h2>
                <button type="button" class="grid size-9 place-items-center rounded-lg text-muted hover:bg-chip" x-on:click="thread.open = false" aria-label="Close thread"><x-lucide-x class="size-5" aria-hidden="true" /></button>
            </header>
            <div x-ref="threadList" class="flex-1 overflow-y-auto px-3 py-3">
                <template x-if="thread.parent">
                    <div class="border-b border-line pb-2">
                        <template x-for="m in [thread.parent]" :key="m.id">@include('school.chat._message', ['inThread' => 'true'])</template>
                    </div>
                </template>
                <p class="m-0 my-2 text-xs font-semibold text-muted" x-text="thread.replies.length + (thread.replies.length === 1 ? ' reply' : ' replies')"></p>
                <template x-for="m in thread.replies" :key="m.id">@include('school.chat._message', ['inThread' => 'true'])</template>
            </div>
            @if ($isMember)
                <div class="border-t border-line p-3">
                    <div x-show="thread.error" x-cloak class="mb-2 rounded-xl bg-danger-50 px-3 py-2 text-sm text-danger" x-text="thread.error"></div>
                    <div class="relative flex items-end gap-2">
                        @include('school.chat._mentions', ['target' => 'thread'])
                        <label class="grid size-10 flex-none cursor-pointer place-items-center rounded-xl text-muted hover:bg-chip" title="Attach files">
                            <x-lucide-paperclip class="size-5" aria-hidden="true" />
                            <input type="file" multiple class="sr-only" x-on:change="addFiles($event.target.files, 'thread'); $event.target.value = ''">
                        </label>
                        <textarea x-ref="threadComposer" rows="1" class="field max-h-32 min-h-10 resize-none py-2" placeholder="Reply…" x-model="thread.draft" x-on:input="onInput($event, 'thread')" x-on:keydown="onKeydown($event, 'thread')" x-on:paste="onPaste($event, 'thread')" aria-label="Reply"></textarea>
                        <x-button variant="brand" icon="send-horizontal" type="button" x-on:click="sendReply()" x-bind:disabled="thread.sending" aria-label="Send reply" />
                    </div>
                </div>
            @endif
        </aside>
    </div>

    <x-drawer name="new-channel" title="New channel" description="A channel for a team or topic, like #exams or #jss3-teachers." :show="$errors->channel->isNotEmpty()">
        <form method="POST" action="{{ route('school.chat.channels.store') }}" class="flex flex-col gap-4" id="new-channel-form" x-data="{ private: false }">
            @csrf
            <x-field label="Name" name="name" bag="channel" placeholder="exams" maxlength="40" required />
            <x-field label="What it’s for" name="topic" bag="channel" placeholder="Exam timetables, invigilation and marking" />
            <label class="flex items-start gap-3 rounded-xl border border-line bg-canvas px-4 py-3">
                <input type="hidden" name="is_private" value="0">
                <input type="checkbox" name="is_private" value="1" x-model="private" class="mt-1 size-4 accent-brand-600">
                <span><span class="block text-sm font-semibold">Private</span><span class="block text-sm text-muted">Only the people you add can see it.</span></span>
            </label>
            <fieldset class="m-0 flex max-h-64 flex-col gap-1 overflow-y-auto border-0 p-0" x-show="private" x-cloak>
                <legend class="mb-1 text-sm font-semibold">Members</legend>
                @foreach ($people as $person)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="members[]" value="{{ $person['id'] }}" class="size-4 accent-brand-600"> {{ $person['name'] }}</label>
                @endforeach
            </fieldset>
        </form>
        <x-slot:footer><x-button variant="brand" icon="check" form="new-channel-form">Create channel</x-button></x-slot:footer>
    </x-drawer>

    <x-drawer name="new-direct" title="New message" description="Up to {{ \App\Models\ChatConversation::MAX_DIRECT - 1 }} colleagues." :show="$errors->direct->isNotEmpty()">
        <form method="POST" action="{{ route('school.chat.direct') }}" class="flex flex-col gap-2" id="new-direct-form" x-data="{ filter: '' }">
            @csrf
            <input type="search" class="field mb-2" placeholder="Find a colleague…" x-model="filter" aria-label="Find a colleague">
            @error('users', 'direct')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
            @foreach ($people as $person)
                <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-[15px] hover:bg-chip" x-show="@js(mb_strtolower($person['name'])).includes(filter.toLowerCase())">
                    <input type="checkbox" name="users[]" value="{{ $person['id'] }}" class="size-4 accent-brand-600"> {{ $person['name'] }}
                </label>
            @endforeach
        </form>
        <x-slot:footer><x-button variant="brand" icon="send" form="new-direct-form">Open conversation</x-button></x-slot:footer>
    </x-drawer>
</x-layouts.app>
