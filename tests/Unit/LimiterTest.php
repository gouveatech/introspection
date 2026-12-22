<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Unit;

use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Limits;
use GouveaTech\Introspection\Model\Truncated;
use GouveaTech\Introspection\Normalization\Limiter;
use PHPUnit\Framework\TestCase;

final class LimiterTest extends TestCase
{
    public function testLongStringsBecomeExplicitTruncationsWithAPreview(): void
    {
        $result = (new Limiter(new Limits(maxStringBytes: 16)))->apply(str_repeat('ç', 20));
        self::assertInstanceOf(Truncated::class, $result);
        self::assertSame('max_string_bytes', $result->limit);
        self::assertSame(str_repeat('ç', 8), $result->preview);
        self::assertSame(24, $result->omitted);
    }

    public function testCollectionsKeepTheirFirstElementsAndCountTheRest(): void
    {
        $limiter = new Limiter(new Limits(maxElements: 2));
        $list = $limiter->apply([1, 2, 3, 4, 5]);
        self::assertIsArray($list);
        self::assertSame([1, 2], array_slice($list, 0, 2));
        self::assertInstanceOf(Truncated::class, $list[2]);
        self::assertSame(3, $list[2]->omitted);

        $map = $limiter->apply(['a' => 1, 'b' => 2, 'c' => 3]);
        self::assertIsArray($map);
        self::assertSame(1, $map['a']);
        self::assertArrayNotHasKey('c', $map);
        self::assertInstanceOf(Truncated::class, $map['$truncated']);
        self::assertSame(1, $map['$truncated']->omitted);
    }

    public function testDeepSubtreesAreReplacedByAMarker(): void
    {
        $result = (new Limiter(new Limits(maxDepth: 3)))->apply(['a' => ['b' => ['c' => ['d' => 1, 'e' => 2]]]]);
        self::assertIsArray($result);
        self::assertIsArray($result['a']);
        self::assertInstanceOf(Truncated::class, $result['a']['b']);
        self::assertSame('max_depth', $result['a']['b']->limit);
    }

    public function testApplyingTheSameLimitsTwiceChangesNothing(): void
    {
        $limiter = new Limiter(new Limits(maxElements: 2, maxStringBytes: 16));
        $once = $limiter->apply(['a' => [1, 2, 3], 'b' => str_repeat('x', 40), 'c' => 'y']);
        self::assertEquals($once, $limiter->apply($once));
    }

    public function testLimitsAreBounded(): void
    {
        foreach ([['maxElements' => 0], ['maxDepth' => 1], ['maxStringBytes' => 1], ['maxOutputBytes' => 10], ['maxElements' => 2_000_000]] as $arguments) {
            try {
                new Limits(...$arguments);
                self::fail('Out-of-range limits were accepted.');
            } catch (InvalidConfigurationException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
