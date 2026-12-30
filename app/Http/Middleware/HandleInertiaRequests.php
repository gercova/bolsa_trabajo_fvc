<?php

namespace App\Http\Middleware;

use App\Models\Enterprise;
use App\Models\StudyProgram;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'inertia-app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'enterprise' => fn () => Enterprise::first() ?? Enterprise::getDefault(),
            'headerPrograms' => fn () => StudyProgram::where('is_active', true)
                ->orderBy('order')
                ->with('meta')
                ->get(['id', 'name', 'slug']),

            'auth' => [
                'user' => fn () => $request->user() ? [
                    'id' => $request->user()->id,
                    'names' => $request->user()->names,
                    'email' => $request->user()->email,
                    'role' => $request->user()->role,
                    'is_student' => method_exists($request->user(), 'isStudent') ? $request->user()->isStudent() : false,
                    'can_manage_job_board' => $request->user()->can('administrar-bolsa-trabajo'),
                    'photo_profile_url' => $request->user()->photo_profile_url,
                ] : null,
            ],

            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'import_errors' => fn () => $request->session()->get('import_errors', []),
            ],
        ]);
    }
}
