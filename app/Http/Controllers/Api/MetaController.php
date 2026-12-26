<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DocumentType;
use App\Models\Structure;
use App\Models\User;
use App\Models\Workflow;
use App\Services\Tasks\TaskScopeResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MetaController extends Controller
{
    public function __construct(
        private readonly TaskScopeResolver $taskScope,
    ) {}

    public function documentTypes(): JsonResponse
    {
        return response()->json(
            DocumentType::query()->where('is_active', true)->orderBy('sort_order')->get()
        );
    }

    public function workflows(): JsonResponse
    {
        return response()->json(
            Workflow::query()
                ->with(['steps' => fn ($q) => $q->orderBy('step_order')])
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
        );
    }

    public function issuingStructure(Request $request, \App\Services\Organization\IssuingStructureResolver $resolver): JsonResponse
    {
        $structure = $resolver->resolve($request->user()->fresh());

        return response()->json([
            'structure' => $structure ? [
                'id' => (int) $structure->id,
                'code' => $structure->code,
                'name' => $structure->name,
                'parent' => $structure->parent?->only(['id', 'code', 'name']),
            ] : null,
        ]);
    }

    public function structures(): JsonResponse
    {
        return response()->json(
            Structure::query()->with('type')->where('is_active', true)->orderBy('sort_order')->get()
        );
    }

    public function users(Request $request): JsonResponse
    {
        $query = User::query()->with(['structure', 'roles'])->where('is_active', true);

        if ($request->filled('structure_id')) {
            $query->where('structure_id', $request->integer('structure_id'));
        }

        $context = $request->string('context')->toString();
        if ($context === 'tasks' && $request->user()) {
            $this->taskScope->constrainUsersQuery($query, $request->user());
        }

        $clearance = $request->string('clearance')->toString();
        $permission = match ($clearance) {
            'confidentiel' => 'mail.view_confidential',
            'tres_confidentiel' => 'mail.view_very_confidential',
            default => null,
        };

        if ($permission) {
            $query->permission([$permission, 'admin.access']);
        }

        $actor = $request->user();
        $canSeeEmail = $actor && $actor->can('admin.access');

        $users = $query->orderBy('name')->get(['id', 'name', 'email', 'structure_id', 'position_title']);

        return response()->json($users->map(function (User $user) use ($canSeeEmail) {
            $payload = [
                'id' => $user->id,
                'name' => $user->name,
                'structure_id' => $user->structure_id,
                'position_title' => $user->position_title,
                'role' => $user->getRoleNames()->first() ?? 'agent',
                'roleCode' => $user->primaryRole()?->code,
                'structure' => $user->structure?->only(['id', 'code', 'name']),
            ];

            if ($canSeeEmail) {
                $payload['email'] = $user->email;
                $payload['roles'] = $user->getRoleNames()->values();
                $payload['homeRoute'] = $user->homeRoute();
            }

            return $payload;
        }));
    }
}
