<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    public function process(ContainerBuilder $container): void
    {
        // Doctrine ORM 4'e hazırlık: şema araçları (migrations, testler) yeni "schema editor" API'sini kullanır.
        if ($container->hasDefinition('doctrine.orm.default_configuration')) {
            $container->getDefinition('doctrine.orm.default_configuration')
                ->addMethodCall('setUseSchemaEditorApi', [true]);
        }
    }
}
