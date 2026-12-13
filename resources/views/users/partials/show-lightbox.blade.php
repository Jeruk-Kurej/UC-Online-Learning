{{-- --- Full-screen image viewer for certificates and activity photos (showLightbox / lightboxUrl on the page) --- --}}
<x-ui.modal open="showLightbox" aria-label="Image viewer" class="z-50 flex items-center justify-center p-4" backdrop-class="absolute inset-0 bg-black/80">
    <div class="relative">
        <img :src="lightboxUrl" alt="" class="max-h-[85vh] max-w-[95vw] rounded-md bg-white object-contain">
        <button type="button" @click="showLightbox = false" class="btn btn-secondary absolute right-2 top-2">Close</button>
    </div>
</x-ui.modal>
