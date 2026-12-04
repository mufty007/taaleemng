<x-layouts.print :title="$route->name.' manifest'" document="Bus manifest" :school="$currentSchool">
    <x-slot:meta>
        <div class="mt-1.5 text-lg font-bold">{{ $route->name }}</div>
        <div class="text-sm text-muted">{{ collect([$route->vehicle, $route->driver_name, $route->times()])->filter()->join(' · ') }}</div>
    </x-slot:meta>

    <table class="mt-4 w-full border-collapse text-[13px]">
        <thead>
            <tr class="bg-brand-50 text-left">
                <th scope="col" class="border border-line px-2 py-1.5">#</th>
                <th scope="col" class="border border-line px-2 py-1.5">Stop</th>
                <th scope="col" class="border border-line px-2 py-1.5">Student</th>
                <th scope="col" class="border border-line px-2 py-1.5">Class</th>
                <th scope="col" class="border border-line px-2 py-1.5">Parent’s phone</th>
                <th scope="col" class="border border-line px-2 py-1.5">AM</th>
                <th scope="col" class="border border-line px-2 py-1.5">PM</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($riders as $index => $rider)
                <tr>
                    <td class="border border-line px-2 py-1">{{ $index + 1 }}</td>
                    <td class="border border-line px-2 py-1">{{ $rider->stop ?? '—' }}</td>
                    <td class="border border-line px-2 py-1 font-medium">{{ $rider->student->registerName() }}</td>
                    <td class="border border-line px-2 py-1">{{ $rider->student->currentEnrolment?->classArm?->displayName() }}</td>
                    <td class="border border-line px-2 py-1 font-mono">{{ \App\Models\User::displayPhone($rider->student->guardians->first()?->phone) }}</td>
                    <td class="border border-line px-2 py-1 text-center">{{ $rider->direction === \App\Enums\RideDirection::Afternoon ? '—' : '☐' }}</td>
                    <td class="border border-line px-2 py-1 text-center">{{ $rider->direction === \App\Enums\RideDirection::Morning ? '—' : '☐' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</x-layouts.print>
