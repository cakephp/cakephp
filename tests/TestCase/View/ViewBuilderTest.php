<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         3.1.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\View;

use Cake\Event\EventManager;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Cake\View\AjaxView;
use Cake\View\Exception\MissingViewException;
use Cake\View\Helper\FormHelper;
use Cake\View\Helper\HtmlHelper;
use Cake\View\JsonView;
use Cake\View\View;
use Cake\View\ViewBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use TestApp\View\AppView;
use TestApp\View\TestViewWithDefaultConfig;

/**
 * View builder test case.
 */
class ViewBuilderTest extends TestCase
{
    public function testSetVar(): void
    {
        $builder = new ViewBuilder();

        $builder->setVar('testing', 'value');
        $this->assertSame('value', $builder->getVar('testing'));
    }

    public function testSetVars(): void
    {
        $builder = new ViewBuilder();

        $data = ['test' => 'val', 'foo' => 'bar'];
        $builder->setVars($data);
        $this->assertEquals($data, $builder->getVars());

        $update = ['test' => 'updated'];
        $builder->setVars($update);
        $this->assertEquals(
            ['foo' => 'bar', 'test' => 'updated'],
            $builder->getVars(),
        );

        $update = ['overwrite' => 'yes'];
        $builder->setVars($update, false);
        $this->assertEquals(
            ['overwrite' => 'yes'],
            $builder->getVars(),
        );
    }

    public function testHasVar(): void
    {
        $builder = new ViewBuilder();

        $this->assertFalse($builder->hasVar('foo'));

        $builder->setVar('foo', 'value');
        $this->assertTrue($builder->hasVar('foo'));

        $builder->setVar('bar');
        $this->assertTrue($builder->hasVar('bar'));
    }

    /**
     * data provider for string properties.
     */
    public static function stringPropertyProvider(): array
    {
        return [
            ['layoutPath', 'Admin/'],
            ['templatePath', 'Admin/'],
            ['plugin', 'TestPlugin'],
            ['layout', 'admin'],
            ['theme', 'TestPlugin'],
            ['template', 'edit'],
            ['name', 'Articles'],
            ['className', JsonView::class],
        ];
    }

    /**
     * data provider for boolean properties.
     * Format: [key, expectedDefault, newValue]
     */
    public static function boolPropertyProvider(): array
    {
        return [
            ['autoLayout', true, false],
        ];
    }

    /**
     * data provider for array properties.
     */
    public static function arrayPropertyProvider(): array
    {
        return [
            ['options', ['key' => 'value']],
        ];
    }

    /**
     * Test string property accessor/mutator methods.
     */
    #[DataProvider('stringPropertyProvider')]
    public function testStringProperties(string $property, string $value): void
    {
        $get = 'get' . ucfirst($property);
        $set = 'set' . ucfirst($property);

        $builder = new ViewBuilder();
        $this->assertNull($builder->{$get}(), 'Default value should be null');
        $this->assertSame($builder, $builder->{$set}($value), 'Setter returns this');
        $this->assertSame($value, $builder->{$get}(), 'Getter gets value.');
    }

    /**
     * Test string property accessor/mutator methods.
     */
    #[DataProvider('boolPropertyProvider')]
    public function testBoolProperties(string $property, bool $default, bool $value): void
    {
        $set = 'enable' . ucfirst($property);
        $get = 'is' . ucfirst($property) . 'Enabled';

        $builder = new ViewBuilder();
        $this->assertSame($default, $builder->{$get}(), 'Default value not as expected');
        $this->assertSame($builder, $builder->{$set}($value), 'Setter returns this');
        $this->assertSame($value, $builder->{$get}(), 'Getter gets value.');
    }

    /**
     * Test array property accessor/mutator methods.
     */
    #[DataProvider('arrayPropertyProvider')]
    public function testArrayProperties(string $property, array $value): void
    {
        $get = 'get' . ucfirst($property);
        $set = 'set' . ucfirst($property);

        $builder = new ViewBuilder();
        $this->assertSame([], $builder->{$get}(), 'Default value should be empty list');
        $this->assertSame($builder, $builder->{$set}($value), 'Setter returns this');
        $this->assertSame($value, $builder->{$get}(), 'Getter gets value.');
    }

    /**
     * Test array property accessor/mutator methods.
     */
    #[DataProvider('arrayPropertyProvider')]
    public function testArrayPropertyMerge(string $property, array $value): void
    {
        $get = 'get' . ucfirst($property);
        $set = 'set' . ucfirst($property);

        $builder = new ViewBuilder();
        $builder->{$set}($value);

        $builder->{$set}(['merged' => 'Merged'], true);
        $this->assertSame(['merged' => 'Merged'] + $value, $builder->{$get}(), 'Should merge');

        $builder->{$set}($value, false);
        $this->assertSame($value, $builder->{$get}(), 'Should replace');
    }

    /**
     * Tests that adding non-assoc and assoc merge properly.
     */
    public function testAddHelpers(): void
    {
        $builder = new ViewBuilder();
        $builder->addHelper('Form');
        $builder->addHelpers(['Form' => ['config' => 'value']]);

        $helpers = $builder->getHelpers();
        $expected = [
            'Form' => [
                'config' => 'value',
            ],
        ];
        $this->assertSame($expected, $helpers);
    }

    /**
     * test building with all the options.
     */
    public function testBuildComplete(): void
    {
        $request = new ServerRequest();
        $response = new Response();
        $events = new EventManager();

        $builder = new ViewBuilder();
        $builder->setName('Articles')
            ->setClassName('Ajax')
            ->setTemplate('edit')
            ->setLayout('default')
            ->setTemplatePath('Articles/')
            ->setHelpers(['Form', 'Html'])
            ->setLayoutPath('Admin/')
            ->setTheme('TestTheme')
            ->setPlugin('TestPlugin')
            ->setVars(['foo' => 'bar', 'x' => 'old']);
        $view = $builder->build(
            $request,
            $response,
            $events,
        );
        $this->assertInstanceOf(AjaxView::class, $view);
        $this->assertSame('edit', $view->getTemplate());
        $this->assertSame('default', $view->getLayout());
        $this->assertSame('Articles/', $view->getTemplatePath());
        $this->assertSame('Admin/', $view->getLayoutPath());
        $this->assertSame('TestPlugin', $view->getPlugin());
        $this->assertSame('TestTheme', $view->getTheme());
        $this->assertSame($request, $view->getRequest());
        $this->assertInstanceOf(Response::class, $view->getResponse());
        $this->assertSame($events, $view->getEventManager());
        $this->assertSame(['foo', 'x'], $view->getVars());
        $this->assertSame('bar', $view->get('foo'));
        $this->assertInstanceOf(HtmlHelper::class, $view->Html);
        $this->assertInstanceOf(FormHelper::class, $view->Form);
    }

    /**
     * Test that the default is AppView.
     */
    public function testBuildAppViewMissing(): void
    {
        static::setAppNamespace('Nope');
        $builder = new ViewBuilder();
        $view = $builder->build();
        $this->assertInstanceOf(View::class, $view);
    }

    /**
     * Test that the default is AppView.
     */
    public function testBuildAppViewPresent(): void
    {
        static::setAppNamespace();
        $builder = new ViewBuilder();
        $view = $builder->build();
        $this->assertInstanceOf(AppView::class, $view);
    }

    /**
     * test missing view class
     */
    public function testBuildMissingViewClass(): void
    {
        $this->expectException(MissingViewException::class);
        $this->expectExceptionMessage('View class `Foo` is missing.');
        $builder = new ViewBuilder();
        $builder->setClassName('Foo');
        $builder->build();
    }

    /**
     * testJsonSerialize()
     */
    public function testJsonSerialize(): void
    {
        $builder = new ViewBuilder();

        $builder
            ->setTemplate('default')
            ->setLayout('test')
            ->setHelpers(['Html'])
            ->setClassName('JsonView');

        $result = json_decode(json_encode($builder), true);

        $expected = [
            'template' => 'default',
            'layout' => 'test',
            'autoLayout' => true,
            'className' => 'JsonView',
            'helpers' => ['Html' => []],
            'configMergeStrategy' => 'deep',
        ];
        $this->assertEquals($expected, $result);

        $result = json_decode(json_encode(unserialize(serialize($builder))), true);
        $this->assertEquals($expected, $result);
    }

    /**
     * testCreateFromArray()
     */
    public function testCreateFromArray(): void
    {
        $builder = new ViewBuilder();

        $builder
            ->setTemplate('default')
            ->setLayout('test')
            ->setHelpers(['Html'])
            ->setClassName('JsonView');

        $result = json_encode($builder);

        $builder = new ViewBuilder();
        $builder->createFromArray(json_decode($result, true));

        $this->assertSame('default', $builder->getTemplate());
        $this->assertSame('test', $builder->getLayout());
        $this->assertEquals(['Html' => []], $builder->getHelpers());
        $this->assertSame('JsonView', $builder->getClassName());
    }

    /**
     * test setOptions() with 1 string param, merge true
     */
    public function testSetOptionsOne(): void
    {
        $builder = new ViewBuilder();
        $this->assertSame($builder, $builder->setOptions(['newOption']));
        $this->assertContains('newOption', $builder->getOptions());
    }

    /**
     * test setOptions() with 2 assoc strings in array, merge true.
     */
    public function testSetOptionsMultiple(): void
    {
        $builder = new ViewBuilder();
        $builder->setOptions(['key' => 'oldOption'], false);

        $option = ['anotherKey' => 'anotherOption', 'key' => 'newOption'];
        $builder->setOptions($option);
        $expects = ['key' => 'newOption', 'anotherKey' => 'anotherOption'];

        $result = $builder->getOptions();
        $this->assertEquals($expects, $result);
    }

    /**
     * test empty params reads _viewOptions.
     */
    public function testReadingViewOptions(): void
    {
        $builder = new ViewBuilder();
        $builder->setOptions(['one', 'two', 'three'], false);

        $this->assertEquals(['one', 'two', 'three'], $builder->getOptions());
    }

    /**
     * test setting $merge `false` overrides correct options.
     */
    public function testMergeFalseViewOptions(): void
    {
        $builder = new ViewBuilder();
        $builder->setOptions(['one', 'two', 'three'], false);

        $expected = ['four', 'five', 'six'];
        $builder->setOptions($expected, false);
        $this->assertEquals($expected, $builder->getOptions());
    }

    /**
     * test _viewOptions is undefined and $opts is null, an empty array is returned.
     */
    public function testUndefinedValidViewOptions(): void
    {
        $builder = new ViewBuilder();
        $builder->setOptions([], false);
        $result = $builder->getOptions();
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testOptionSetGet(): void
    {
        $builder = new ViewBuilder();
        $result = $builder->setOption('foo', 'bar');
        $this->assertSame($builder, $result);
        $this->assertSame('bar', $builder->getOption('foo'));

        $builder->setOption('foo', 'overwrite');
        $this->assertSame('overwrite', $builder->getOption('foo'));

        $this->assertNull($builder->getOption('nonexistent'));
    }

    public function testDisableAutoLayout(): void
    {
        $builder = new ViewBuilder();
        $this->assertTrue($builder->isAutoLayoutEnabled());

        $builder->disableAutoLayout();
        $this->assertFalse($builder->isAutoLayoutEnabled());
    }

    public function testAddHelperChained(): void
    {
        $builder = new ViewBuilder();
        $builder->addHelper('Form')
            ->addHelper('Time')
            ->addHelper('Text');

        $helpers = $builder->getHelpers();
        $expected = [
            'Form' => [],
            'Time' => [],
            'Text' => [],
        ];
        $this->assertSame($expected, $helpers);
    }

    public function testAddHelperOptions(): void
    {
        $builder = new ViewBuilder();
        $builder->addHelper('Form')
            ->addHelper('Text', ['foo' => 'bar']);

        $helpers = $builder->getHelpers();
        $this->assertSame(['foo' => 'bar'], $helpers['Text']);
    }

    public function testAddHelperPluginOptions(): void
    {
        $builder = new ViewBuilder();
        $builder->addHelper('Form', ['some' => 'config']);
        $builder->addHelper('Text', ['foo' => 'bar']);

        $builder->addHelper('MyPlugin.Form');
        $builder->addHelper('MyPlugin.Text', ['foo' => 'other']);

        $helpers = $builder->getHelpers();
        $expected = [
            'Form' => [
                'className' => 'MyPlugin.Form',
            ],
            'Text' => [
                'foo' => 'other',
                'className' => 'MyPlugin.Text',
            ],
        ];

        $this->assertSame($expected, $helpers);
    }

    /**
     * Test that the default merge strategy is MERGE_DEEP for backward compatibility.
     *
     * @see https://github.com/cakephp/cakephp/issues/18879
     */
    public function testBuildMergeOptionsDefault(): void
    {
        $builder = new ViewBuilder();

        $this->assertSame(
            ViewBuilder::MERGE_DEEP,
            $builder->getConfigMergeStrategy(),
            'Default merge strategy should be MERGE_DEEP for BC',
        );
    }

    /**
     * Test that options are deep merged by default (BC behavior).
     * This tests deep merging for both associative and non-associative arrays.
     *
     * @see https://github.com/cakephp/cakephp/issues/18879
     */
    public function testBuildWithDeepMergeOptions(): void
    {
        $builder = new ViewBuilder();
        $builder->setClassName(TestViewWithDefaultConfig::class);
        $builder->setOption('myOption', ['new' => 'value', 'non-assoc' => ['z']]);

        $view = $builder->build();

        // With deep merge (default for BC):
        // - Associative arrays are recursively merged (value + new)
        // - Non-associative arrays are appended (x, y + z)
        $expected = [
            'value' => ['sub' => 'val'], // From default
            'non-assoc' => ['x', 'y', 'z'], // Default array + new value appended
            'new' => 'value', // New key
        ];
        $this->assertSame(
            $expected,
            $view->getConfig('myOption'),
            'Deep merge (default) recursively merges assoc arrays and appends non-assoc arrays',
        );
    }

    /**
     * Test that shallow merge can be explicitly enabled.
     * This ensures that array options set via ViewBuilder replace
     * default config arrays instead of deep merging them, for both
     * associative and non-associative arrays.
     *
     * @see https://github.com/cakephp/cakephp/issues/18879
     */
    public function testBuildWithShallowMergeOptions(): void
    {
        $builder = new ViewBuilder();
        $builder->setClassName(TestViewWithDefaultConfig::class);
        $builder->setOption('myOption', ['new' => 'value', 'list' => ['a', 'b']]);
        $builder->setConfigMergeStrategy(ViewBuilder::MERGE_SHALLOW);

        $view = $builder->build();

        // With shallow merge, the entire myOption array is replaced
        $expected = ['new' => 'value', 'list' => ['a', 'b']];
        $this->assertSame(
            $expected,
            $view->getConfig('myOption'),
            'Shallow merge replaces entire array, both assoc and non-assoc',
        );
    }

    /**
     * testJsonSerializeInvalidViewVar()
     */
    #[DataProvider('invalidViewVarProvider')]
    public function testJsonSerializeInvalidViewVar(mixed $value, string $message): void
    {
        $builder = new ViewBuilder();
        $builder->setVar('item', $value);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $builder->jsonSerialize();
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidViewVarProvider(): array
    {
        return [
            'closure' => [fn(): bool => true, 'Failed serializing the `Closure` object in the `item` view var'],
            'resource' => [
                fopen('php://memory', 'r'),
                'Failed serializing the `stream` resource in the `item` view var',
            ],
        ];
    }
}
