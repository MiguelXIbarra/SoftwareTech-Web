<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Milestone;

class ProjectMilestoneService
{
    /**
     * Sincroniza y guarda los hitos financieros de un proyecto.
     */
    public function syncMilestones(Project $proyecto, array $incomingMilestones, ?string $currency = 'MXN'): array
    {
        $projectCurrency = strtoupper($currency ?: 'MXN');
        if (!in_array($projectCurrency, ['MXN', 'USD'])) {
            $projectCurrency = 'MXN';
        }
        $proyecto->update(['currency' => $projectCurrency]);

        $incomingIds = [];

        foreach ($incomingMilestones as $item) {
            $cost = floatval($item['cost'] ?? 0);
            $name = trim($item['name'] ?? 'Hito');
            $itemCurrency = !empty($item['currency']) && in_array(strtoupper($item['currency']), ['MXN', 'USD'])
                ? strtoupper($item['currency'])
                : $projectCurrency;

            if (!empty($item['id'])) {
                $milestone = Milestone::where('project_id', $proyecto->id)->find($item['id']);
                if ($milestone) {
                    $milestone->update([
                        'name' => $name,
                        'cost' => $cost,
                        'currency' => $itemCurrency,
                    ]);
                    $incomingIds[] = $milestone->id;
                    continue;
                }
            }

            $newMilestone = Milestone::create([
                'project_id' => $proyecto->id,
                'name' => $name,
                'cost' => $cost,
                'currency' => $itemCurrency,
                'is_paid' => false,
                'due_date' => now()->addMonths(1),
                'status' => 'pending',
            ]);
            $incomingIds[] = $newMilestone->id;

            NotificationService::notifyMilestone($newMilestone, 'created');
        }

        // Eliminar los hitos que fueron retirados en la interfaz
        Milestone::where('project_id', $proyecto->id)
            ->whereNotIn('id', $incomingIds)
            ->delete();

        return $proyecto->milestones()->get()->all();
    }
}
