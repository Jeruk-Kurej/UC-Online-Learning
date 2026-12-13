@props(['labels', 'statusesWithReason'])

<x-ui.modal id="statusModal" open="showStatusModal" :escape="false" aria-labelledby="modal-title" class="z-50 overflow-y-auto">
    <div class="relative flex min-h-full items-center justify-center p-4">
        <form id="statusForm" :action="review.url" method="POST" class="modal-panel space-y-5">
            @csrf
            <div>
                <h2 id="modal-title" class="card-title">Change status</h2>
                <p class="mt-1 text-base text-gray-600" id="businessNameDisplay" x-text="review.url ? 'Updating: ' + review.name : ''"></p>
            </div>

            <div>
                <label for="statusSelect" class="field-label">New status</label>
                <select name="status" id="statusSelect" x-model="review.status" class="field-input">
                    @foreach ($labels as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div id="reasonField" x-show="@js($statusesWithReason).includes(review.status)">
                <label for="rejection_reason" class="field-label">Message to the owner</label>
                <textarea name="rejection_reason" id="rejection_reason" x-model="review.reason" rows="3" class="field-input" placeholder="Say what to change, or why it was rejected."></textarea>
            </div>

            <x-forms.actions>
                <button type="button" @click="showStatusModal = false" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Save status</button>
            </x-forms.actions>
        </form>
    </div>
</x-ui.modal>
