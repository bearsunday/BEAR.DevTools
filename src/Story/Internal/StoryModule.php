<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\DeclaredMethodLinker;
use BEAR\EventSourcing\RecordedMethods;
use BEAR\EventSourcing\Resource\ResourceObservationModule;
use BEAR\EventSourcing\Resource\SensitiveParamsFilter;
use BEAR\Resource\LinkerInterface;
use Override;
use Ray\Di\AbstractModule;

/**
 * Wraps an application module to follow #[Link]-declared methods and record every request into a SemanticLogger.
 *
 * @internal
 */
final class StoryModule extends AbstractModule
{
    /** @param list<string> $redactedParams */
    public function __construct(AbstractModule $module, array $redactedParams = [])
    {
        $declared = new class ($module) extends AbstractModule {
            #[Override]
            protected function configure(): void
            {
                $this->bind(LinkerInterface::class)->to(DeclaredMethodLinker::class);
            }
        };

        parent::__construct(new ResourceObservationModule(
            methods: new RecordedMethods(RecordedMethods::WITH_READS),
            module: $declared,
            paramsFilter: new SensitiveParamsFilter($redactedParams),
        ));
    }

    #[Override]
    protected function configure(): void
    {
    }
}
