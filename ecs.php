<?php

declare(strict_types=1);

use PhpCsFixer\Fixer\Import\GlobalNamespaceImportFixer;
use Symplify\EasyCodingStandard\Config\ECSConfig;

return ECSConfig::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests', __DIR__ . '/migrations', __DIR__ . '/config', __DIR__ . '/public'])
    ->withSkip([__DIR__ . '/config/reference.php', __DIR__ . '/tests/e2e'])
    ->withRootFiles()
    ->withPreparedSets(psr12: true, perCs: true, common: true, cleanCode: true)
    ->withConfiguredRule(GlobalNamespaceImportFixer::class, [
        'import_classes' => false,
    ]);
