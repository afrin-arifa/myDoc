@extends('layouts.app')

@section('title', "Today's queue | myDoc")

@php
    use App\Http\Controllers\Doctor\DoctorQueueController as Queue;
    $inAssistant = $workspace->inAssistantWorkspace();
@endphp

@section('content')
    <div class="doctor-workspace" data-auto-refresh="60"><div class="container-fluid doctor-workspace__container">
        <x-assistant.workspace-banner class="mb-4" />
        <div class="doctor-page-header">
            <div>
                <p class="doctor-eyebrow">{{ today()->format('l, F j') }}</p>
                <h1 class="doctor-page-title">Today's queue{{ $inAssistant ? ' for '.$doctorProfile->user->name : '' }}</h1>
                <p class="text-secondary mb-0">Today's confirmed visits in time order. The page refreshes itself every minute.</p>
            </div>
            <a class="btn btn-outline-primary btn-sm" href="{{ $workspace->url('doctor.queue') }}"><i class="fa-solid fa-rotate me-1" aria-hidden="true"></i>Refresh</a>
        </div>

        @if (session('status'))
            <x-ui.alert type="success" role="status">{{ session('status') }}</x-ui.alert>
        @endif
        @if ($errors->any())
            <x-ui.alert type="danger" role="alert">{{ $errors->first() }}</x-ui.alert>
        @endif

        <dl class="queue-counts" aria-label="Today's numbers">
            <div><dt>Visits today</dt><dd data-queue-count="total">{{ $counts['total'] }}</dd></div>
            <div><dt>Waiting</dt><dd data-queue-count="waiting">{{ $counts['waiting'] }}</dd></div>
            <div><dt>Not arrived yet</dt><dd data-queue-count="expected">{{ $counts['expected'] }}</dd></div>
            <div><dt>Done</dt><dd data-queue-count="done">{{ $counts['done'] }}</dd></div>
        </dl>

        @if ($rows->isEmpty())
            <x-ui.empty-state icon="fa-solid fa-mug-hot" title="No visits today" message="Confirmed appointments for today will appear here." />
        @else
            <ol class="queue-list">
                @foreach ($rows as $row)
                    @php
                        $appointment = $row['appointment'];
                        $patient = $appointment->patient;
                        $stage = Queue::STAGES[$row['stage']];
                        $isNext = $appointment->id === $nextId;
                    @endphp
                    <li @class(['queue-row', 'queue-row--next' => $isNext, 'queue-row--done' => $row['stage'] === Queue::STAGE_DONE]) data-queue-row="{{ $appointment->id }}" data-queue-stage="{{ $row['stage'] }}">
                        <div class="queue-row__time">
                            <strong>{{ $appointment->slot->starts_at->format('g:i') }}</strong>
                            <span>{{ $appointment->slot->starts_at->format('A') }}</span>
                        </div>
                        <div class="queue-row__patient">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <a class="queue-row__name" href="{{ $workspace->url('doctor.appointments.show', $appointment) }}">{{ $patient->name }}</a>
                                @if ($isNext)<span class="badge text-bg-primary">Next</span>@endif
                                <span class="badge text-bg-{{ $stage['tone'] }}">{{ $stage['label'] }}</span>
                                @if ($row['paid'] === true)
                                    <span class="badge text-bg-light"><i class="fa-solid fa-check me-1 text-success" aria-hidden="true"></i>Paid</span>
                                @elseif ($row['paid'] === false && $appointment->consultation_fee > 0)
                                    <span class="badge text-bg-light">Not paid</span>
                                @endif
                            </div>
                            <p class="queue-row__meta">
                                {{ $patient->patient_number }} · {{ $appointment->reference() }}@if ($appointment->slot->location) · {{ $appointment->slot->location->name }}@endif
                                @if ($appointment->arrived_at) · arrived {{ $appointment->arrived_at->format('g:i A') }}@endif
                            </p>
                            @if ($patient->hasMedicalAlerts())
                                <p class="queue-row__alert"><i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>@if (filled($patient->allergies))Allergy: {{ $patient->allergies }}@endif @if (filled($patient->allergies) && filled($patient->chronic_conditions)) · @endif @if (filled($patient->chronic_conditions))Hx: {{ $patient->chronic_conditions }}@endif</p>
                            @endif
                        </div>
                        <div class="queue-row__actions">
                            @if ($canMarkArrival && $appointment->status === 'confirmed' && ! $row['final'])
                                @if ($appointment->arrived_at)
                                    <form method="POST" action="{{ $workspace->url('doctor.appointments.arrived.undo', $appointment) }}">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-link px-1" type="submit">Undo arrival</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ $workspace->url('doctor.appointments.arrived', $appointment) }}" data-disable-on-submit>
                                        @csrf
                                        <button class="btn btn-sm btn-success" type="submit"><i class="fa-solid fa-person-walking-arrow-right me-1" aria-hidden="true"></i>Arrived</button>
                                    </form>
                                @endif
                            @endif
                            @if ($canPrepare && ! $row['final'])
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('assistant.workspace.appointments.prepare', ['doctorProfile' => $doctorProfile, 'appointment' => $appointment]) }}"><i class="fa-solid fa-clipboard-list me-1" aria-hidden="true"></i>{{ $row['draft']?->prepared_at ? 'Update' : 'Prepare' }}</a>
                            @endif
                            @if ($row['final'])
                                <a class="btn btn-sm btn-outline-primary" href="{{ $workspace->url('doctor.prescriptions.show', $row['final']) }}"><i class="fa-solid fa-file-prescription me-1" aria-hidden="true"></i>{{ $row['final']->number }}</a>
                            @elseif ($canWrite && $row['draft'])
                                <a @class(['btn btn-sm', 'btn-primary' => $isNext, 'btn-outline-primary' => ! $isNext]) href="{{ route('doctor.prescriptions.edit', $row['draft']) }}"><i class="fa-solid fa-pen me-1" aria-hidden="true"></i>Continue</a>
                            @elseif ($canWrite)
                                <a @class(['btn btn-sm', 'btn-primary' => $isNext, 'btn-outline-primary' => ! $isNext]) href="{{ route('doctor.prescriptions.create', $appointment) }}"><i class="fa-solid fa-file-prescription me-1" aria-hidden="true"></i>Write</a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </div></div>
@endsection
