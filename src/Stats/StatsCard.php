<?php
declare(strict_types=1);

namespace Pyx\Stats;

use Pyx\Deck\WhiteCard;
use Pyx\Deck\BlackCard;

final readonly class StatsCard
{
    public function __construct(public ?int $cardId, public ?string $cardText)
    {
        if (($cardId === null) === ($cardText === null)) {
            throw new \InvalidArgumentException(
                "A statistics card must contain either an ID or text.",
            );
        }
    }

    public static function white(WhiteCard $card): self
    {
        return $card->id > 0
            ? new self($card->id, null)
            : new self(null, $card->text);
    }

    public static function black(BlackCard $card): self
    {
        return $card->id > 0
            ? new self($card->id, null)
            : new self(null, $card->text);
    }

    /** @return array{cardId:int,cardText:null}|array{cardId:null,cardText:string} */
    public function toArray(): array
    {
        return $this->cardId !== null
            ? ["cardId" => $this->cardId, "cardText" => null]
            : ["cardId" => null, "cardText" => $this->cardText ?? ""];
    }
}
