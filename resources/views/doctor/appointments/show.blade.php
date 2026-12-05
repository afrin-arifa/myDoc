@extends('layouts.app')

@section('title', 'Appointment details | myDoc')

@section('content')
    @php
        $slot = $appointment->slot;
        $patient = $appointment->patient;
        $isOpen = $appointment->status === 'confirmed' || $appointment->isAwaitingApproval();
        $canCancel = $isOpen && $workspace->routeAvailable('doctor.appointments.cancel') && auth()->user()->can('cancel', $appointment);
        $canComplete = $appointment->status === 'confirmed' && $workspace->routeAvailable('doctor.appointments.complete');
        $when = match (true) {
            $slot->starts_at->isToday() => 'Today',
            $slot->starts_at->isTomorrow() => 'Tomorrow',
            $slot->starts_at->isYesterday() => 'Yesterday',
            default => $slot->starts_at->diffForHumans(['parts' => 1]),
        };
    @endphp
    <div class="container py-5 appointment-detail">
        <a class="back-link mb-4" href="{{ $workspace->url('doctor.appointments.index') }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Back to appointments</a>
        <x-assistant.workspace-banner class="mb-4" />
        <header class="appointment-detail__header">
            <div>
                <p class="hero__eyebrow mb-2">{{ $workspace->inAssistantWorkspace() ? 'Doctor Assistant' : 'Doctor space' }}</p>
                <h1 class="h2 mb-0">Appointment details</h1>
            </div>
            <span class="appointment-detail__reference">{{ $appointment->reference() }}</span>
        </header>

        <section class="appointment-detail__summary" aria-label="Patient and time">
            <div class="appointment-detail__patient">
                <x-ui.avatar :name="$patient->name" :src="$patient->photoUrl()" size="lg" />
                <div>
                    <h2 class="appointment-detail__name">{{ $patient->name }}@if ($patient->is_walk_in) <span class="badge text-bg-light align-middle">Walk-in</span>@endif</h2>
                    <p class="appointment-detail__contact"><i class="fa-regular {{ $patient->email ? 'fa-envelope' : 'fa-address-card' }}" aria-hidden="true"></i>{{ $patient->contactLabel() }}</p>
                    @if ($workspace->inAssistantWorkspace())
                        <p class="appointment-detail__contact"><i class="fa-solid fa-user-doctor" aria-hidden="true"></i>With {{ $slot->doctorProfile->user->name }}</p>
                    @endif
                </div>
            </div>
            <div @class(['appointment-detail__when', 'is-today' => $slot->starts_at->isToday()])>
                <x-ui.status-badge :status="$appointment->displayStatus()" />
                <span class="appointment-detail__date"><i class="fa-regular fa-calendar" aria-hidden="true"></i>{{ $slot->starts_at->format('D, M j, Y') }}</span>
                <span class="appointment-detail__time"><i class="fa-regular fa-clock" aria-hidden="true"></i>{{ $slot->starts_at->format('g:i A') }} – {{ $slot->ends_at->format('g:i A') }}<span class="appointment-detail__relative">{{ $when }}</span></span>
            </div>
        </section>

        <dl class="appointment-detail__facts">
            <div class="appointment-detail__fact">
                <dt><i class="fa-regular fa-clock" aria-hidden="true"></i>Requested</dt>
                <dd>{{ ($appointment->booked_at ?? $appointment->created_at)?->format('M j, Y g:i A') ?? 'Not recorded' }}</dd>
            </div>
            <div class="appointment-detail__fact">
                <dt><i class="fa-solid fa-location-dot" aria-hidden="true"></i>Location</dt>
                <dd><x-appointments.location :location="$slot->location" /></dd>
            </div>
            <div class="appointment-detail__fact">
                <dt><i class="fa-solid fa-stethoscope" aria-hidden="true"></i>Consultation</dt>
                <dd><x-appointments.consultation-type :type="$appointment->consultation_type" /></dd>
            </div>
            <div class="appointment-detail__fact">
                <dt><i class="fa-regular fa-money-bill-1" aria-hidden="true"></i>{{ App\Services\ConsultationFee::label($appointment->fee_type) ?? 'Consultation fee' }}</dt>
                <dd @class(['text-secondary' => $appointment->consultation_fee === null]) data-appointment-fee>{{ App\Services\ConsultationFee::format($appointment->consultation_fee) }}</dd>
            </div>
        </dl>

        <section class="appointment-detail__notes" aria-label="Visit details">
            @if ($appointment->consultation_type === 'physical')
                <p><strong>Visit details:</strong> In-person appointment at the configured clinic location.</p>
            @elseif ($appointment->status === 'confirmed')
                <p><strong>Online visit:</strong> No voice/video provider is configured yet.</p>
            @endif
            @if ($appointment->status === 'booked' && ! $appointment->isAwaitingApproval())
                <p class="text-secondary" data-request-expiring><strong>Not approved in time:</strong> this request's time has started, so it can no longer be approved and will be marked as expired automatically.</p>
            @endif
            <x-appointments.follow-up-links :appointment="$appointment" audience="staff" />
            @if ($appointment->cancelled_at)
                <p><strong>Cancelled:</strong> {{ $appointment->cancelled_at->format('D, M j, Y g:i A') }}</p>
            @endif
            @if ($appointment->status === 'cancelled' && $appointment->cancellation_reason)
                <div class="appointment-detail__reason">
                    <strong>Cancellation reason (staff only):</strong>
                    <p class="mb-0" data-cancellation-reason>{{ $appointment->cancellation_reason }}</p>
                </div>
            @endif
        </section>

        @if ($appointment->arrived_at || ($canMarkArrival && $appointment->canMarkArrival()))
            <section class="appointment-detail__arrival" aria-label="Arrival" data-appointment-arrival>
                @if ($appointment->arrived_at)
                    <p class="mb-0 small"><span class="badge text-bg-success me-1"><i class="fa-solid fa-person-walking-arrow-right me-1" aria-hidden="true"></i>Arrived</span>{{ $appointment->arrived_at->format('g:i A') }}@if ($appointment->arrivedBy) · marked by {{ $appointment->arrivedBy->name }}@endif</p>
                    @if ($canMarkArrival && $appointment->status === 'confirmed')
                        <form method="POST" action="{{ $workspace->url('doctor.appointments.arrived.undo', $appointment) }}">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-link" type="submit">Undo arrival</button>
                        </form>
                    @endif
                @else
                    <p class="mb-0 small text-secondary">Has the patient come in for today's visit?</p>
                    <form method="POST" action="{{ $workspace->url('doctor.appointments.arrived', $appointment) }}" data-disable-on-submit>
                        @csrf
                        <button class="btn btn-sm btn-success" type="submit"><i class="fa-solid fa-person-walking-arrow-right me-1" aria-hidden="true"></i>Patient arrived</button>
                    </form>
                @endif
            </section>
        @endif

        @if ($currentPrescription || $draftPrescription || $canWritePrescription || $canPrepareVisit)
            <section class="appointment-detail__prescription" aria-labelledby="prescription-heading" data-appointment-prescription>
                <div>
                    <h2 class="h6 mb-1" id="prescription-heading"><span class="rx-symbol-inline" aria-hidden="true">Rx</span> Prescription</h2>
                    @if ($currentPrescription)
                        <p class="mb-0 small text-secondary">{{ $currentPrescription->number }} · finalised {{ $currentPrescription->finalised_at->format('M j, Y g:i A') }}@if ($currentPrescription->version > 1) · version {{ $currentPrescription->version }}@endif</p>
                    @endif
                    @if ($draftPrescription)
                        <p class="mb-0 small text-secondary">{{ $draftPrescription->revision_of_id ? 'Revision' : 'Draft' }} saved {{ $draftPrescription->updated_at->diffForHumans() }}, not final yet.</p>
                    @endif
                    @if ($preparedDraft)
                        <p class="mb-0 small text-success" data-visit-prepared><i class="fa-solid fa-clipboard-check me-1" aria-hidden="true"></i>Prepared by {{ $preparedDraft->preparer?->name ?? 'an assistant' }} at {{ $preparedDraft->prepared_at->format('g:i A') }}</p>
                    @elseif (! $currentPrescription && ! $draftPrescription)
                        <p class="mb-0 small text-secondary">No prescription yet.</p>
                    @endif
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @if ($currentPrescription)
                        <a class="btn btn-sm btn-outline-primary" href="{{ $workspace->url('doctor.prescriptions.show', $currentPrescription) }}">View</a>
                        <a class="btn btn-sm btn-primary" href="{{ $workspace->url('doctor.prescriptions.print', $currentPrescription) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print me-1" aria-hidden="true"></i>Print</a>
                    @endif
                    @if ($canPrepareVisit)
                        <a class="btn btn-sm btn-primary" href="{{ route('assistant.workspace.appointments.prepare', ['doctorProfile' => $appointment->slot->doctorProfile, 'appointment' => $appointment]) }}"><i class="fa-solid fa-clipboard-list me-1" aria-hidden="true"></i>{{ $preparedDraft ? 'Update preparation' : 'Prepare visit' }}</a>
                    @endif
                    @if ($draftPrescription)
                        <a class="btn btn-sm btn-primary" href="{{ route('doctor.prescriptions.edit', $draftPrescription) }}"><i class="fa-solid fa-pen me-1" aria-hidden="true"></i>Continue writing</a>
                    @elseif (! $currentPrescription && $canWritePrescription)
                        <a class="btn btn-sm btn-primary" href="{{ route('doctor.prescriptions.create', $appointment) }}"><i class="fa-solid fa-file-prescription me-1" aria-hidden="true"></i>Write prescription</a>
                    @endif
                </div>
            </section>
        @endif

        @if ($canViewPayments)
            @php($paidPayment = $payments->firstWhere('status', App\Models\Payment::STATUS_PAID))
            <section class="appointment-detail__payment" aria-labelledby="payment-heading" data-appointment-payment>
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div>
                        <h2 class="h6 mb-1" id="payment-heading"><i class="fa-regular fa-money-bill-1 me-1 text-primary" aria-hidden="true"></i>Payment</h2>
                        @if ($paidPayment)
                            <p class="mb-0 small"><span class="badge text-bg-success me-1">Paid</span>{{ $paidPayment->amountLabel() }} · {{ $paidPayment->methodLabel() }} · {{ $paidPayment->paid_at->format('M j, Y g:i A') }}</p>
                        @elseif ($amountDue !== null)
                            <p class="mb-0 small"><span class="badge text-bg-warning me-1">Not paid</span>{{ App\Services\ConsultationFee::format($amountDue) }} due</p>
                        @else
                            <p class="mb-0 small text-secondary">{{ $notPayableReason }}</p>
                        @endif
                    </div>
                    @if ($canRecordPayment)
                        <button class="btn btn-sm btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#record-payment" aria-expanded="{{ $errors->hasAny(['method', 'reference', 'note']) ? 'true' : 'false' }}" aria-controls="record-payment"><i class="fa-solid fa-plus me-1" aria-hidden="true"></i>Record payment</button>
                    @endif
                </div>
                @error('payment')<div class="text-danger small mt-2">{{ $message }}</div>@enderror

                @if ($canRecordPayment)
                    <form @class(['collapse', 'show' => $errors->hasAny(['method', 'reference', 'note']), 'payment-form']) id="record-payment" method="POST" action="{{ $workspace->url('doctor.payments.store', $appointment) }}" data-disable-on-submit>
                        @csrf
                        <fieldset>
                            <legend class="form-label small mb-1">How did the patient pay {{ App\Services\ConsultationFee::format($amountDue) }}?</legend>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach (App\Models\Payment::COUNTER_METHODS as $value => $label)
                                    <input class="btn-check" type="radio" name="method" id="payment_method_{{ $value }}" value="{{ $value }}" @checked(old('method', 'cash') === $value)>
                                    <label class="btn btn-sm btn-outline-primary" for="payment_method_{{ $value }}">{{ $label }}</label>
                                @endforeach
                            </div>
                            @error('method')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        </fieldset>
                        <div class="row g-2 mt-1">
                            <div class="col-md-5">
                                <label class="form-label small mb-1" for="payment_reference">Transaction ID <span class="text-secondary">(bKash, Nagad, card, bank)</span></label>
                                <input class="form-control form-control-sm @error('reference') is-invalid @enderror" id="payment_reference" name="reference" maxlength="100" value="{{ old('reference') }}">
                            </div>
                            <div class="col-md-7">
                                <label class="form-label small mb-1" for="payment_note">Note <span class="text-secondary">(optional)</span></label>
                                <input class="form-control form-control-sm @error('note') is-invalid @enderror" id="payment_note" name="note" maxlength="255" value="{{ old('note') }}">
                            </div>
                        </div>
                        <button class="btn btn-sm btn-primary mt-2" type="submit">Record {{ App\Services\ConsultationFee::format($amountDue) }} received</button>
                    </form>
                @endif

                @if ($payments->isNotEmpty())
                    <ul class="payment-history">
                        @foreach ($payments as $payment)
                            <li>
                                <div>
                                    <span @class(['badge me-1', 'text-bg-success' => $payment->isPaid(), 'text-bg-light' => in_array($payment->status, ['refunded', 'failed'], true), 'text-bg-danger' => $payment->status === 'needs_review'])>{{ $payment->statusLabel() }}</span>
                                    {{ $payment->amountLabel() }} · {{ $payment->methodLabel() }}
                                    @if ($payment->reference)<span class="text-secondary"> · {{ $payment->reference }}</span>@endif
                                    <span class="d-block small text-secondary">
                                        {{ ($payment->paid_at ?? $payment->created_at)->format('M j, Y g:i A') }}@if ($payment->recorder) · {{ $payment->isOnline() ? 'paid online by' : 'recorded by' }} {{ $payment->recorder->name }}@endif
                                        @if ($payment->refund_reason) · refunded: {{ $payment->refund_reason }}@endif
                                        @if ($payment->gateway_message) · {{ $payment->gateway_message }}@endif
                                    </span>
                                </div>
                                <div class="d-flex flex-wrap gap-2 align-items-start">
                                    @if ($payment->paid_at)
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ $workspace->url('doctor.payments.receipt', $payment) }}" target="_blank" rel="noopener">Receipt</a>
                                    @endif
                                    @if ($canRefundPayments && in_array($payment->status, ['paid', 'needs_review'], true) && $workspace->routeAvailable('doctor.payments.refund'))
                                        <details class="payment-refund">
                                            <summary class="btn btn-sm btn-outline-danger">Refund</summary>
                                            <form method="POST" action="{{ route('doctor.payments.refund', $payment) }}" data-confirm="Mark {{ $payment->amountLabel() }} as refunded to the patient?">
                                                @csrf
                                                <label class="form-label small mb-1" for="refund_reason_{{ $payment->id }}">Reason</label>
                                                <input class="form-control form-control-sm" id="refund_reason_{{ $payment->id }}" name="refund_reason" maxlength="255" required>
                                                @if ($payment->isOnline())<p class="small text-secondary my-1">Return the money from your payment gateway merchant panel too.</p>@endif
                                                <button class="btn btn-sm btn-danger mt-1" type="submit">Mark refunded</button>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        @if ($isOpen || $canBookFollowUp || ($canStart && $workspace->routeAvailable('doctor.appointments.start')))
            <div class="appointment-detail__actions">
                <div class="appointment-detail__action-group">
                    @if ($appointment->isAwaitingApproval())
                        <form method="POST" action="{{ $workspace->url('doctor.appointments.confirm', $appointment) }}">
                            @csrf
                            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-check me-1" aria-hidden="true"></i>Confirm</button>
                        </form>
                    @endif
                    @if ($canStart && $workspace->routeAvailable('doctor.appointments.start'))
                        <details class="consultation-launch">
                            <summary class="btn btn-primary">Start now</summary>
                            <div class="consultation-launch__menu">
                                <p class="small text-secondary mb-2">This is a {{ $appointment->consultation_type }} consultation.</p>
                                <form method="POST" action="{{ route('doctor.appointments.start', $appointment) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-primary w-100" type="submit">{{ ucfirst($appointment->consultation_type) }} call</button>
                                </form>
                            </div>
                        </details>
                    @endif
                    @if ($canComplete)
                        <form method="POST" action="{{ route('doctor.appointments.complete', $appointment) }}">
                            @csrf
                            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-check-double me-1" aria-hidden="true"></i>Mark completed</button>
                        </form>
                    @endif
                    @if ($isOpen)
                        <a class="btn btn-outline-primary" href="{{ $workspace->url('doctor.appointments.reschedule', $appointment) }}"><i class="fa-regular fa-calendar me-1" aria-hidden="true"></i>Reschedule</a>
                    @endif
                    @if ($canBookFollowUp)
                        <a class="btn btn-outline-primary" href="{{ $workspace->url('doctor.appointments.create', ['follow_up' => $appointment->getRouteKey()]) }}"><i class="fa-solid fa-rotate-right me-1" aria-hidden="true"></i>Book follow-up</a>
                    @endif
                </div>
                @if ($appointment->isAwaitingApproval() || $canCancel)
                    <div class="appointment-detail__action-group">
                        @if ($appointment->isAwaitingApproval())
                            <form method="POST" action="{{ $workspace->url('doctor.appointments.reject', $appointment) }}">
                                @csrf
                                <button class="btn btn-outline-danger" type="submit">Reject</button>
                            </form>
                        @endif
                        @if ($canCancel)
                            <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#cancel-appointment">Cancel appointment</button>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>

    @if ($canCancel)
        <div class="modal fade" id="cancel-appointment" tabindex="-1" aria-labelledby="cancel-appointment-title" aria-hidden="true"
            @if ($errors->has('reason')) data-show-on-load @endif>
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" method="POST" action="{{ $workspace->url('doctor.appointments.cancel', $appointment) }}" data-disable-on-submit>
                    @csrf
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="cancel-appointment-title">Cancel this appointment?</h2>
                        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>{{ $appointment->patient->name }}'s appointment on {{ $appointment->slot->starts_at->format('D, M j, Y g:i A') }} will be cancelled and the patient will be notified by email (and SMS if they opted in). This cannot be undone.</p>
                        <label class="form-label" for="reason">Reason for cancelling</label>
                        <textarea class="form-control @error('reason') is-invalid @enderror" id="reason" name="reason" rows="3" required
                            maxlength="{{ App\Services\DoctorAppointmentService::CANCELLATION_REASON_MAX_LENGTH }}" aria-describedby="reason_help">{{ old('reason') }}</textarea>
                        @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text" id="reason_help">Visible to clinic staff only. It is not sent to the patient.</div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Keep appointment</button>
                        <button class="btn btn-danger" type="submit" data-loading-text="Cancelling…">Cancel appointment</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection
