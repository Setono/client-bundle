<?php

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return (new Configuration())
    // The service config ships with the bundle, but Composer doesn't autoload it, so the analyser wouldn't scan it
    ->addPathToScan(__DIR__ . '/config', isDev: false)

    // setono/client generates the client ids with symfony/uid when the default client context creates a client, so src/ doesn't reference it, only the tests
    ->ignoreErrorsOnPackage('symfony/uid', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])

    // The bundle's config/services.php injects DoctrineBundle's database_connection and tags the schema listener doctrine.event_listener
    // by their names, so neither src/ nor config/ references DoctrineBundle's classes
    ->ignoreErrorsOnPackage('doctrine/doctrine-bundle', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
;
