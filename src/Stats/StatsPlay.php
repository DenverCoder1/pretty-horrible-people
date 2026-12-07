<?php
declare(strict_types=1);

namespace Pyx\Stats;

final readonly class StatsPlay
{
    public function __construct(
        public int $index,
        public StatsCard $card,
        public bool $isWinner,
    ) {}

    /** @return array{index:int,cardId:int|null,cardText:string|null,isWinner:bool} */
    public function toArray(): array
    {
        return [
            "index" => $this->index,
            "cardId" => $this->card->cardId,
            "cardText" => $this->card->cardText,
            "isWinner" => $this->isWinner,
        ];
    }
}
