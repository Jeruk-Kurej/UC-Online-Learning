<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

abstract class Controller
{
    use AuthorizesRequests, ValidatesRequests;

    // --- Request values ---

    /**
     * A filter or search value as text. A list sent in its place (`?search[]=x`, as bots do) counts as not given, instead of breaking the page.
     */
    protected function textInput(Request $request, string $key, string $default = ''): string
    {
        $value = $request->input($key, $default);

        return is_scalar($value) ? (string) $value : $default;
    }

    /**
     * Several of them at once, for the filter fields of a list page.
     *
     * @return array<string, string>
     */
    protected function textInputs(Request $request, array $keys): array
    {
        return collect($keys)->mapWithKeys(fn (string $key) => [$key => $this->textInput($request, $key)])->all();
    }

    // --- Replies ---

    /**
     * JSON for the pages' fetch calls, a redirect back with a flash message otherwise. Pages refuse in their own way: the
     * JSON status of a refusal, and whether its message goes to the error bag under a field or to the "error" flash.
     */
    protected function reply(Request $request, string $message, bool $success = true, array $data = [], int $failureStatus = 422, ?string $errorField = null): RedirectResponse|JsonResponse
    {
        if ($request->ajax() || $request->wantsJson()) {
            return new JsonResponse(['success' => $success, 'message' => $message] + $data, $success ? 200 : $failureStatus);
        }

        if ($success) {
            return back()->with('success', $message);
        }

        return $errorField ? back()->withErrors([$errorField => $message]) : back()->with('error', $message);
    }

    /**
     * The rows of a filtered list, for its fetch call; Vary keeps browsers from serving the partial as the full page.
     */
    protected function listPartial(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Vary', 'X-Requested-With');
    }

    // --- Current user ---

    protected function currentUserIsAdmin(): bool
    {
        return (bool) request()->user()?->isAdmin();
    }

    /**
     * Where Cancel on a business or work profile form leads: the admin list for admins, "my businesses" for everyone else.
     */
    protected function venturesHomeUrl(): string
    {
        return $this->currentUserIsAdmin() ? route('businesses.admin') : route('businesses.my');
    }
}
