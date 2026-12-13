<div x-data="toastStack(@js($options))" @notify.window="add($event)" class="{{ $class }}">
    <template x-for="toast in toasts" :key="toast.id">
        <x-flash.toast-item />
    </template>
</div>
