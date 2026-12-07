<?php

declare(strict_types=1);

namespace BEAR\Dev\Halo;

use BEAR\Dev\DevInvoker;
use BEAR\Resource\Invoker;
use BEAR\Resource\InvokerInterface;
use BEAR\Resource\RenderInterface;
use Override;
use Ray\Di\AbstractModule;
use Ray\Di\Name;
use Ray\Di\Scope;

final class HaloModule extends AbstractModule
{
    private const ORIGINAL = 'original';

    /** @param AbstractModule $module A built module, or the module whose configure() installs this one */
    public function __construct(AbstractModule $module)
    {
        $this->renameRenderer($module);

        parent::__construct($module);
    }

    private function renameRenderer(AbstractModule $module): void
    {
        $container = $module->getContainer();
        if (isset($container->getContainer()[RenderInterface::class . '-' . Name::ANY])) {
            $container->move(RenderInterface::class, Name::ANY, RenderInterface::class, self::ORIGINAL);

            return;
        }

        $module->rename(RenderInterface::class, self::ORIGINAL);
    }

    #[Override]
    protected function configure(): void
    {
        $this->bind(InvokerInterface::class)->annotatedWith(self::ORIGINAL)->to(Invoker::class);
        $this->bind(InvokerInterface::class)->to(DevInvoker::class);
        $this->bind(RenderInterface::class)->to(HaloRenderer::class)->in(Scope::SINGLETON);
        $this->bind(TemplateLocator::class);
    }
}
