<?php

namespace App\Support;

/**
 * Side-by-side placement of overlapping Appointments within one day. Each
 * Appointment gets a lane, and the lane count of its overlap group, so the
 * grid can split the width between them.
 */
final class Lanes
{
    /**
     * @param  array<int, array{start: int, end: int}>  $items  start and end in minutes
     * @return array<int, array{lane: int, lanes: int}> keyed like the input
     */
    public static function assign(array $items): array
    {
        $keys = array_keys($items);
        usort($keys, fn ($a, $b) => [$items[$a]['start'], $items[$a]['end']] <=> [$items[$b]['start'], $items[$b]['end']]);

        // Overlap groups: each maps its Appointments to a lane.
        $groups = [];
        $current = -1;
        $laneEnds = [];
        $groupEnd = 0;

        foreach ($keys as $key) {
            $item = $items[$key];

            if ($current < 0 || $item['start'] >= $groupEnd) {
                $current++;
                $groups[$current] = [];
                $laneEnds = [];
                $groupEnd = 0;
            }

            $lane = 0;
            while (isset($laneEnds[$lane]) && $laneEnds[$lane] > $item['start']) {
                $lane++;
            }

            $laneEnds[$lane] = $item['end'];
            $groups[$current][$key] = $lane;
            $groupEnd = max($groupEnd, $item['end']);
        }

        $result = [];
        foreach ($groups as $group) {
            $lanes = max($group) + 1;

            foreach ($group as $key => $lane) {
                $result[$key] = ['lane' => $lane, 'lanes' => $lanes];
            }
        }

        return $result;
    }
}
