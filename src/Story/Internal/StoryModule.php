<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\AppMeta\Meta;
use BEAR\Dev\DeclaredMethodLinker;
use BEAR\EventSourcing\RecordedMethods;
use BEAR\EventSourcing\Resource\ResourceObservationModule;
use BEAR\EventSourcing\Resource\SensitiveParamsFilter;
use BEAR\Package\Module;
use BEAR\Package\Module\ResourceObjectModule;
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

    /**
     * @param non-empty-string $appName
     * @param non-empty-string $context
     */
    public static function appModule(
        string $appName,
        string $context = 'app',
        AbstractModule|null $overrideModule = null,
    ): AbstractModule {
        $meta = new Meta($appName, $context);
        $module = (new Module())($meta, $context);
        if ($overrideModule instanceof AbstractModule) {
            $module->override($overrideModule);
        }

        $module->install(new ResourceObjectModule($meta->getResourceListGenerator()));

        return $module;
    }

    #[Override]
    protected function configure(): void
    {
    }
}
