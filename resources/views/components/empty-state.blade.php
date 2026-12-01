@props(['icon' => 'bi-inbox', 'title' => 'No records found', 'message' => 'Try adjusting your filters or create a new record.'])
<div class="text-center py-5 px-3">
    <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-light text-secondary mb-3" style="width: 56px; height: 56px;">
        <i class="bi {{ $icon }} fs-4"></i>
    </div>
    <h6 class="fw-semibold mb-1">{{ $title }}</h6>
    <p class="text-muted small mb-3">{{ $message }}</p>
    {{ $slot }}
</div>
