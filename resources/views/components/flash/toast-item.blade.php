{{-- --- One toast inside the x-for of the toast stack (uses toast, styles and remove() of the Alpine component around it) --- --}}
<div class="toast" :class="styles[toast.type]?.class" role="status">
    <i class="bi mt-0.5 text-lg" :class="[styles[toast.type]?.icon, styles[toast.type]?.iconColor]" aria-hidden="true"></i>
    <p class="flex-1 text-base text-gray-900" x-text="toast.message"></p>
    <button type="button" @click="remove(toast.id)" class="-m-1 rounded p-2 text-gray-600 hover:bg-gray-100 hover:text-gray-900" aria-label="Close message">
        <i class="bi bi-x-lg" aria-hidden="true"></i>
    </button>
</div>
