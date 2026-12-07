<?php
declare(strict_types=1);

namespace Pyx\Stats;

use Pyx\Deck\CardSet;

final readonly class StatsDeck
{
    public function __construct(
        public int $index,
        public ?int $cardSetId,
        public string $code,
        public string $name,
    ) {}

    public static function from(int $index, CardSet $deck): self
    {
        return new self(
            $index,
            $deck->id > 0 ? $deck->id : null,
            $deck->code,
            $deck->name,
        );
    }

    /** @return array{index:int,cardSetId:int|null,code:string,name:string} */
    public function toArray(): array
    {
        return [
            "index" => $this->index,
            "cardSetId" => $this->cardSetId,
            "code" => $this->code,
            "name" => $this->name,
        ];
    }
}
