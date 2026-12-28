<?php
declare(strict_types=1);

use Rector\Caching\ValueObject\Storage\FileCacheStorage;
use Rector\Config\RectorConfig;

$cacheDir = getenv('RECTOR_CACHE_DIR') ?: sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rector';

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/config',
        __DIR__ . '/contrib',
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])

    ->withCache(
        cacheClass: FileCacheStorage::class,
        cacheDirectory: $cacheDir,
    )

    ->reportUnusedSkips()

    ->withPhpSets()
    ->withAttributesSets()

    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
    )

    ->withRules([
        \Rector\PHPUnit\CodeQuality\Rector\Foreach_\SimplifyForeachInstanceOfRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\FuncCall\AssertFuncCallToPHPUnitAssertRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertCompareOnCountableWithMethodToAssertCountRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertComparisonToSpecificMethodRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertEmptyNullableObjectToAssertInstanceofRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertEqualsToSameRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertFalseStrposToContainsRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertInstanceOfComparisonRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertIssetToSpecificMethodRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertNotOperatorRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertSameBoolNullToSpecificMethodRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertSameTrueFalseToAssertTrueFalseRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertTrueFalseToSpecificMethodRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\FlipAssertRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\UseSpecificWillMethodRector::class,
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\UseSpecificWithMethodRector::class,
        \Rector\PHPUnit\PHPUnit60\Rector\MethodCall\GetMockBuilderGetMockToCreateMockRector::class,
        \Rector\Privatization\Rector\Class_\FinalizeTestCaseClassRector::class,
    ])

    ->withSkip([
        __DIR__ . '/tests/test_app/templates',
        __DIR__ . '/tests/test_app/Plugin/TestPlugin/templates',
        \Rector\CodeQuality\Rector\ClassMethod\ExplicitReturnNullRector::class,
        \Rector\CodeQuality\Rector\FuncCall\CompactToVariablesRector::class,
        \Rector\CodeQuality\Rector\If_\ConsecutiveNullCompareReturnsToNullCoalesceQueueRector::class,
        \Rector\CodeQuality\Rector\If_\SimplifyIfReturnBoolRector::class,
        \Rector\CodeQuality\Rector\Include_\AbsolutizeRequireAndIncludePathRector::class,
        \Rector\CodeQuality\Rector\Isset_\IssetOnPropertyObjectToPropertyExistsRector::class,
        \Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector::class,
        \Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector::class => [
            __DIR__ . '/tests/test_app/TestApp/Controller/TestController.php',
            __DIR__ . '/tests/test_app/TestApp/Attribute/Resolver/Fixture/TestController.php',
        ],
        \Rector\DeadCode\Rector\ClassMethod\RemoveNullTagValueNodeRector::class,
        \Rector\DeadCode\Rector\ClassMethod\RemoveUnusedConstructorParamRector::class,
        \Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPrivateMethodRector::class => [
            __DIR__ . '/tests/test_app/TestApp/Controller/TestController.php',
            __DIR__ . '/tests/test_app/TestApp/Attribute/Resolver/Fixture/TestController.php',
        ],
        \Rector\DeadCode\Rector\Node\RemoveNonExistingVarAnnotationRector::class,
        \Rector\Php56\Rector\FuncCall\PowToExpRector::class,
        \Rector\Php81\Rector\Property\ReadOnlyPropertyRector::class,
        \Rector\TypeDeclaration\Rector\ArrowFunction\AddArrowFunctionReturnTypeRector::class,
        \Rector\TypeDeclaration\Rector\ClassMethod\StrictArrayParamDimFetchRector::class,
        \Rector\TypeDeclaration\Rector\Closure\AddClosureNeverReturnTypeRector::class,
        \Rector\TypeDeclaration\Rector\Closure\ClosureReturnTypeRector::class,
        \Rector\Php85\Rector\Property\AddOverrideAttributeToOverriddenPropertiesRector::class,
        \Rector\Php74\Rector\Property\RestoreDefaultNullToNullableTypePropertyRector::class,

        // Manual - only appliable for part of the code
        \Rector\CodeQuality\Rector\Equal\UseIdenticalOverEqualWithSameTypeRector::class,
        \Rector\DeadCode\Rector\Expression\RemoveDeadStmtRector::class => [
            __DIR__ . '/tests/TestCase/View/CellTest.php',
            __DIR__ . '/tests/TestCase/Http/ServerRequestTest.php',
            __DIR__ . '/tests/TestCase/Http/MessageTraitTest.php',
            __DIR__ . '/tests/TestCase/ORM/EntityTest.php',
        ],
        \Rector\PHPUnit\CodeQuality\Rector\FuncCall\AssertFuncCallToPHPUnitAssertRector::class => [
            // assert() narrows types there, it is not an assertion of a test
            __DIR__ . '/src/TestSuite/TestCase.php',
        ],
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertIssetToSpecificMethodRector::class => [
            // isset() on a nested key, skipped by the rule since rectorphp/rector-phpunit#901
            __DIR__ . '/tests/TestCase/Core/Configure/Engine/IniConfigTest.php',
            __DIR__ . '/tests/TestCase/Http/ServerRequestTest.php',
            __DIR__ . '/tests/TestCase/I18n/DateTimeTest.php',
            __DIR__ . '/tests/TestCase/Utility/HashTest.php',
        ],
        \Rector\Privatization\Rector\Class_\FinalizeTestCaseClassRector::class => [
            // extended by other tests
            __DIR__ . '/tests/TestCase/Database/Driver/MysqlTest.php',
            __DIR__ . '/tests/TestCase/Database/Expression/FunctionExpressionTest.php',
            __DIR__ . '/tests/TestCase/Database/Schema/MysqlSchemaDialectTest.php',
            __DIR__ . '/tests/TestCase/Datasource/Paging/NumericPaginatorTest.php',
            __DIR__ . '/tests/TestCase/ORM/Behavior/TranslateBehaviorEavTest.php',
        ],
        \Rector\Php55\Rector\String_\StringClassNameToClassConstantRector::class => [
            // tests of class names and callables given as strings
            __DIR__ . '/tests/TestCase/Container/Definition/DefinitionAggregateTest.php',
            __DIR__ . '/tests/TestCase/Database/Query/SelectQueryTest.php',
        ],

        // Newly aggressive in rector 2.4 - keep the bump behavior-neutral:
        // adds declare(strict_types=1) to test fixtures/config (out of scope here),
        \Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector::class,
        // and rewrites `$x ?: []` in ways that can change behavior on undefined/empty values.
        \Rector\DeadCode\Rector\Ternary\RemoveUselessTernaryRector::class,

        // New in rector 2.5 - skipped to keep the version bump behavior-neutral.
        \Rector\DeadCode\Rector\ClassMethod\RemoveReturnTagIncompatibleWithNativeTypeRector::class => [
            __DIR__ . '/src/Collection/CollectionInterface.php',
        ],
        \Rector\Php80\Rector\NotIdentical\MbStrContainsRector::class,
        // New in rector 2.7 - skipped to keep the version bump behavior-neutral.
        \Rector\CodeQuality\Rector\Concat\DirnameDirConcatStringToDirectStringPathRector::class,
        // New in rector 2.8
        \Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector::class,
        \Rector\TypeDeclaration\Rector\ClassLike\AddVoidReturnTypeWhereNoReturnRector::class => [
            __DIR__ . '/tests/test_app/TestApp/Controller/CakesController.php',
            __DIR__ . '/tests/test_app/TestApp/Controller/PostsController.php',
            __DIR__ . '/tests/test_app/TestApp/Controller/ThemePostsController.php',
            __DIR__ . '/tests/test_app/TestApp/Controller/ViewPostsController.php',
        ],
    ]);
