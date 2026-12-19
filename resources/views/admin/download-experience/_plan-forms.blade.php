<div class="download-plan-form-registry" aria-hidden="true">
    @foreach($plans as $plan)
        <form id="plan-form-{{ $plan->id }}" method="POST" action="{{ route('admin.download-experience.plans.update', $plan) }}">
            @csrf @method('PUT')
            <input type="hidden" name="is_free" value="0">
            <input type="hidden" name="premium_eligible" value="0">
            <input type="hidden" name="ad_free" value="0">
            <input type="hidden" name="priority_processing" value="0">
            <input type="hidden" name="bulk_downloads" value="0">
            <input type="hidden" name="allow_upscaling" value="0">
            <input type="hidden" name="formats_present" value="1">
        </form>
    @endforeach
</div>
