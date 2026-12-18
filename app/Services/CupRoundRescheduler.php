<?php

declare(strict_types=1);

namespace App\Services;

use Sports\Game\Against;
use Sports\Game\State;

final class CupRoundRescheduler
{
    /**
     * @param list<Against> $games All cup games in one competition.
     * @param list<int> $from
     * @param list<int> $to
     * @return list<array{game: Against, target: int}>
     */
    public function plan(array $games, array $from, array $to): array
    {
        $selectedRound = null;
        $selected = [];
        foreach ($games as $game) {
            $index = array_search($game->getGameRoundNumber(), $from, true);
            if ($index === false) {
                continue;
            }
            $round = $game->getRound()->getNumberAsValue();
            if ($selectedRound !== null && $selectedRound !== $round) {
                throw new \RuntimeException('Source game rounds span multiple cup rounds');
            }
            $selectedRound = $round;
            $selected[] = ['game' => $game, 'target' => $to[$index]];
        }
        if ($selectedRound === null) {
            return [];
        }

        $poules = [];
        foreach ($games as $game) {
            $round = $game->getRound()->getNumberAsValue();
            $number = $game->getGameRoundNumber();
            if ($round === $selectedRound) {
                if (!in_array($number, $from, true)) {
                    throw new \RuntimeException('Cup round contains unexpected game rounds');
                }
                if ($game->getState() !== State::Created || !$game->getScores()->isEmpty()
                    || $game->getHomeExtraPoints() !== 0 || $game->getAwayExtraPoints() !== 0) {
                    throw new \RuntimeException('Cup round contains started games or scores');
                }
                $poules[spl_object_id($game->getPoule())][] = $number;
            } elseif (($round < $selectedRound && $number >= $to[0])
                || ($round > $selectedRound && $number <= $to[count($to) - 1])) {
                throw new \RuntimeException('Target game rounds conflict with another cup round');
            }
        }
        foreach ($poules as $numbers) {
            sort($numbers);
            if ($numbers !== $from) {
                throw new \RuntimeException('Cup tie does not contain exactly the source game rounds');
            }
        }
        return $selected;
    }
}
