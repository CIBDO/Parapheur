<?php

namespace App\Services\Organization;

use App\Models\Structure;
use App\Models\User;

class IssuingStructureResolver
{
    public function __construct(
        private readonly OrganizationalContextResolver $contexts,
    ) {}

    public function resolve(User $user): ?Structure
    {
        $context = $this->contexts->resolve($user);
        $candidates = [];

        if ($context->assignmentId !== null) {
            if ($context->unitStructureId) {
                $candidates[] = $context->unitStructureId;
            } elseif ($user->structure_id && $this->belongsTo((int) $user->structure_id, $context->structureId)) {
                $candidates[] = (int) $user->structure_id;
            } else {
                $candidates[] = $context->structureId;
            }
        }

        $candidates[] = $user->structure_id;

        $today = now()->toDateString();
        $assignments = $user->structureAssignments()
            ->where('status', 'active')
            ->where(function ($q) use ($today) {
                $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today);
            })
            ->orderBy('id')
            ->pluck('structure_id');

        foreach ($assignments as $id) {
            $candidates[] = (int) $id;
        }

        foreach (array_unique(array_filter($candidates)) as $id) {
            $structure = Structure::query()->with('parent:id,code,name')
                ->whereKey($id)->where('is_active', true)->first();
            if ($structure) {
                return $structure;
            }
        }

        return null;
    }

    private function belongsTo(int $structureId, ?int $ancestorId): bool
    {
        $seen = [];
        $current = $structureId;

        while ($current && ! isset($seen[$current])) {
            if ($current === $ancestorId) {
                return true;
            }
            $seen[$current] = true;
            $current = (int) Structure::query()->whereKey($current)->value('parent_id');
        }

        return false;
    }
}
