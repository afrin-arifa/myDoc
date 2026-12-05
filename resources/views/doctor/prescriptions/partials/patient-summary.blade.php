{{-- The patient's last prescriptions with this doctor and latest reports, beside the writer. --}}
<section class="doctor-panel rx-summary" aria-labelledby="rx-summary-heading">
    <h2 class="doctor-panel__title mb-3" id="rx-summary-heading">Patient history</h2>

    <h3 class="rx-summary__heading">Previous prescriptions</h3>
    @forelse ($history as $previous)
        <article class="rx-summary__item">
            <div class="d-flex justify-content-between gap-2">
                <strong>{{ $previous->finalised_at->format('M j, Y') }}</strong>
                <a class="small" href="{{ route('doctor.prescriptions.show', $previous) }}" target="_blank" rel="noopener">{{ $previous->number }}</a>
            </div>
            @if ($previous->diagnosis)<p class="mb-1 small">Dx: {{ Str::limit($previous->diagnosis, 120) }}</p>@endif
            @if ($previous->items->isNotEmpty())
                <p class="mb-0 small text-secondary">{{ $previous->items->map(fn ($item) => $item->medicine.($item->dose ? ' ('.$item->dose.')' : ''))->implode(', ') }}</p>
            @endif
        </article>
    @empty
        <p class="small text-secondary">No earlier prescriptions from you.</p>
    @endforelse

    <h3 class="rx-summary__heading mt-3">Latest reports</h3>
    @forelse ($documents as $document)
        <div class="rx-summary__document">
            <i class="{{ $document->isPreviewableImage() ? 'fa-regular fa-file-image' : 'fa-regular fa-file-pdf' }}" aria-hidden="true"></i>
            <div class="min-w-0">
                <a class="small d-block text-truncate" href="{{ route('medical-documents.download', $document) }}">{{ $document->displayTitle() }}</a>
                <span class="small text-secondary">{{ $document->categoryLabel() }} · {{ $document->created_at->format('M j, Y') }}</span>
            </div>
        </div>
    @empty
        <p class="small text-secondary mb-0">No reports uploaded.</p>
    @endforelse
</section>
