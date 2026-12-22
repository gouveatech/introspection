<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Fixtures\Php;

#[SpyAttribute('first'), SpyAttribute(new SpyDefault())]
final class ReportService extends BaseService implements Reporting
{
    use Timestamps;

    public function __construct(
        #[SpyAttribute(new SpyDefault())] private readonly SpyDefault $clock = new SpyDefault(),
        public readonly int|string $limit = 10,
        string ...$tags,
    ) {
        Spy::$events[] = 'constructor called with ' . count($tags) . ' tags and ' . $this->clock::class;
    }

    public function name(): string
    {
        Spy::$events[] = 'method called';

        return 'reports';
    }

    /** @param list<class-string> $options */
    #[SpyAttribute(new SpyDefault())]
    public function report(string $title, ?SpyDefault &$out = null, array $options = [SpyDefault::class]): string
    {
        Spy::$events[] = 'method called';

        return $title;
    }

    protected function hidden(): void
    {
    }
}
