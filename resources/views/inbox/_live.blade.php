{{-- The conversation list, refreshed live (Reverb) or every 20 seconds. Expects $feedUrl, $threadUlid, $messages, $viewerIsSchool. --}}
<div x-data="liveThread(@js(['feed' => $feedUrl, 'thread' => $threadUlid, 'user' => auth()->id(), 'school' => $currentSchool->id]))" x-ref="list" class="flex max-h-[60vh] min-h-48 flex-col gap-3 overflow-y-auto rounded-2xl bg-canvas p-4" aria-live="polite">
    @include('inbox._messages')
</div>
