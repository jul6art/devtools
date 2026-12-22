<?php

declare(strict_types=1);

use Jul6Art\DevTools\Bridge\Mate\WorkflowTools;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

// Read by Mate, in its own container: DevTools never loads it.
return static function (ContainerConfigurator $container): void {
    $container->services()->set(WorkflowTools::class)->args(['%mate.root_dir%']);
};
