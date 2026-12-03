<?php

namespace Tests\Unit\Procurement;

use App\Services\Procurement\PackagingConverter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PackagingConverterTest extends TestCase
{
    protected PackagingConverter $converter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->converter = new PackagingConverter;
    }

    public function test_default_box_conversion(): void
    {
        $this->assertSame(432, $this->converter->piecesPerBox(36, 12));
        $this->assertSame(1008, $this->converter->mixToPieces(2, 4, 0, 36, 12));
    }

    public function test_unit_conversion(): void
    {
        $this->assertSame(72, $this->converter->toPieces(2, 'packets', 36, 12));
        $this->assertSame(864, $this->converter->toPieces(2, 'boxes', 36, 12));
    }

    public function test_rejects_non_positive(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->converter->toPieces(0, 'pcs', 36, 12);
    }

    public function test_line_amount_uses_bcmath(): void
    {
        $this->assertSame('5500.00', $this->converter->lineAmount(1000, '5.5000'));
    }
}
