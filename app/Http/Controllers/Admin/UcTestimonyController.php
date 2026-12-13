<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class UcTestimonyController extends Controller
{
    public function adminIndex(Request $request): View|Response
    {
        $search = trim($this->textInput($request, 'search'));
        $featured = $this->textInput($request, 'featured');

        $query = User::withTestimony();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                    ->orWhere('testimony', 'LIKE', "%{$search}%");
            });
        }

        if ($featured === '1') {
            $query->where('is_featured_testimony', true);
        } elseif ($featured === '0') {
            $query->where('is_featured_testimony', false);
        }

        $users = $query->orderByDesc('submitted_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(12);

        $totalTestimonies = User::withTestimony()->count();
        $featuredTestimonies = User::withTestimony()->where('is_featured_testimony', true)->count();

        if ($request->ajax()) {
            return $this->listPartial('uc-testimonies.partials.list', compact('users', 'search'));
        }

        return view('uc-testimonies.admin', [
            'users' => $users,
            'totalTestimonies' => $totalTestimonies,
            'featuredTestimonies' => $featuredTestimonies,
            'filters' => $this->textInputs($request, ['search', 'featured']),
        ]);
    }

    public function toggleFeatured(Request $request, User $user): JsonResponse
    {
        if (! $user->is_visible) {
            return new JsonResponse(['success' => false, 'message' => 'Cannot feature an invisible user.'], 400);
        }

        $user->is_featured_testimony = ! $user->is_featured_testimony;
        $user->save();

        return new JsonResponse([
            'success' => true,
            'is_featured' => $user->is_featured_testimony,
            'message' => 'Testimony featured status updated successfully.',
        ]);
    }
}
