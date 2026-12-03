<?php

namespace App\Services\Procurement;

use InvalidArgumentException;

class PackagingConverter
{
    public function assertPositiveInt(int $value, string $field): void
    {
        if ($value < 1) {
            throw new InvalidArgumentException("{$field} must be a positive integer.");
        }
    }

    public function piecesPerBox(int $piecesPerPacket, int $packetsPerBox): int
    {
        $this->assertPositiveInt($piecesPerPacket, 'pieces_per_packet');
        $this->assertPositiveInt($packetsPerBox, 'packets_per_box');

        return $piecesPerPacket * $packetsPerBox;
    }

    /**
     * Convert entry quantity in a unit to base pieces.
     * No silent rounding — quantity must already be an integer.
     */
    public function toPieces(int $quantity, string $unit, int $piecesPerPacket, int $packetsPerBox): int
    {
        $this->assertPositiveInt($quantity, 'quantity');
        $this->assertPositiveInt($piecesPerPacket, 'pieces_per_packet');
        $this->assertPositiveInt($packetsPerBox, 'packets_per_box');

        return match (strtolower($unit)) {
            'pcs', 'pieces', 'piece' => $quantity,
            'packets', 'packet', 'pkt' => $quantity * $piecesPerPacket,
            'boxes', 'box' => $quantity * $this->piecesPerBox($piecesPerPacket, $packetsPerBox),
            default => throw new InvalidArgumentException("Unsupported packaging unit: {$unit}"),
        };
    }

    /**
     * Expand mixed boxes/packets/pieces into total base pieces.
     */
    public function mixToPieces(
        int $boxes,
        int $packets,
        int $pieces,
        int $piecesPerPacket,
        int $packetsPerBox
    ): int {
        if ($boxes < 0 || $packets < 0 || $pieces < 0) {
            throw new InvalidArgumentException('Quantities cannot be negative.');
        }

        $this->assertPositiveInt($piecesPerPacket, 'pieces_per_packet');
        $this->assertPositiveInt($packetsPerBox, 'packets_per_box');

        $total = ($boxes * $this->piecesPerBox($piecesPerPacket, $packetsPerBox))
            + ($packets * $piecesPerPacket)
            + $pieces;

        if ($total < 1) {
            throw new InvalidArgumentException('Total quantity in pieces must be at least 1.');
        }

        return $total;
    }

    /**
     * @return array{pcs:int, packets:int, rem_pcs:int, boxes:int, rem_after_box:int, pkts_text:string, boxes_text:string}
     */
    public function breakdown(int $totalPcs, int $piecesPerPacket = 36, int $packetsPerBox = 12): array
    {
        if ($totalPcs < 0) {
            throw new InvalidArgumentException('total pieces cannot be negative.');
        }

        $this->assertPositiveInt($piecesPerPacket, 'pieces_per_packet');
        $this->assertPositiveInt($packetsPerBox, 'packets_per_box');

        $pcsPerBox = $this->piecesPerBox($piecesPerPacket, $packetsPerBox);
        $boxes = intdiv($totalPcs, $pcsPerBox);
        $remAfterBox = $totalPcs % $pcsPerBox;
        $packets = intdiv($totalPcs, $piecesPerPacket);
        $remPcs = $totalPcs % $piecesPerPacket;
        $pktsInRem = intdiv($remAfterBox, $piecesPerPacket);
        $pcsInRem = $remAfterBox % $piecesPerPacket;

        return [
            'pcs' => $totalPcs,
            'packets' => $packets,
            'rem_pcs' => $remPcs,
            'boxes' => $boxes,
            'rem_after_box' => $remAfterBox,
            'pkts_text' => "{$packets} Pkts + {$remPcs} pcs",
            'boxes_text' => "{$boxes} Box, {$pktsInRem} Pkt, {$pcsInRem} pc",
        ];
    }

    public function lineAmount(int $totalPieces, string $unitRate): string
    {
        return bcmul((string) $totalPieces, $unitRate, 2);
    }
}
