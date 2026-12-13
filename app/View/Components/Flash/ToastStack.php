<?php

namespace App\View\Components\Flash;

use Illuminate\Support\ViewErrorBag;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Toasts raised by scripts. The guest layout has no page-level session toasts, so there the stack is pre-filled from the session, stays five seconds, and has no limit.
 */
class ToastStack extends Component
{
    /** @var array<string, mixed> */
    public array $options;

    public string $class;

    public function __construct(public bool $guest = false)
    {
        $this->class = $guest ? 'toast-stack' : 'flex flex-col gap-3';
        $this->options = [
            'initial' => $guest ? $this->sessionMessages() : [],
            'timeout' => $guest ? 5000 : 4000,
            'max' => $guest ? null : 3,
            'styles' => Message::STYLES,
        ];
    }

    public function render(): View
    {
        return view('components.flash.toast-stack');
    }

    /** @return array<int, array{message: string, type: string}> */
    private function sessionMessages(): array
    {
        $messages = [];

        foreach (['success', 'error', 'status'] as $type) {
            if (session($type)) {
                $messages[] = ['message' => (string) session($type), 'type' => $type];
            }
        }

        $errors = session('errors');
        if ($errors instanceof ViewErrorBag) {
            foreach ($errors->all() as $error) {
                $messages[] = ['message' => $error, 'type' => 'error'];
            }
        }

        return $messages;
    }
}
