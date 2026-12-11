<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         5.5.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\I18n\Extractor;

use Cake\I18n\Extractor\MessageCatalog;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;

class MessageCatalogTest extends TestCase
{
    public function testAdd(): void
    {
        $catalog = new MessageCatalog();
        $catalog->add('default', 'Hello')
            ->add('admin', 'One', 'ctx', 'Many', '/app/file.twig', 12);

        $this->assertSame([
            [
                'domain' => 'default',
                'msgid' => 'Hello',
                'context' => null,
                'plural' => null,
                'file' => null,
                'line' => 0,
            ],
            [
                'domain' => 'admin',
                'msgid' => 'One',
                'context' => 'ctx',
                'plural' => 'Many',
                'file' => '/app/file.twig',
                'line' => 12,
            ],
        ], $catalog->getMessages());
        $this->assertSame([], $catalog->getErrors());
    }

    public function testAddFromFunction(): void
    {
        $catalog = new MessageCatalog();

        $this->assertTrue($catalog->addFromFunction('__', ['Hello'], line: 1));
        $this->assertTrue($catalog->addFromFunction('__dxn', ['admin', 'ctx', 'One', 'Many', 'ignored'], line: 2));

        $messages = $catalog->getMessages();
        $this->assertSame(['default', 'Hello', null, null, 1], [
            $messages[0]['domain'],
            $messages[0]['msgid'],
            $messages[0]['context'],
            $messages[0]['plural'],
            $messages[0]['line'],
        ]);
        $this->assertSame(['admin', 'One', 'ctx', 'Many', 2], [
            $messages[1]['domain'],
            $messages[1]['msgid'],
            $messages[1]['context'],
            $messages[1]['plural'],
            $messages[1]['line'],
        ]);
    }

    public function testAddFromFunctionMissingArguments(): void
    {
        $catalog = new MessageCatalog();

        $this->assertFalse($catalog->addFromFunction('__d', ['admin'], '/app/file.twig', 3));
        $this->assertSame([], $catalog->getMessages());
        $this->assertSame([
            ['marker' => '__d', 'file' => '/app/file.twig', 'line' => 3, 'content' => 'admin'],
        ], $catalog->getErrors());
    }

    public function testAddFromFunctionCustomMap(): void
    {
        $catalog = new MessageCatalog();
        $functions = ['t' => ['singular'], 'tc' => ['context', 'singular']];

        $this->assertTrue($catalog->addFromFunction('tc', ['menu', 'Open'], functions: $functions));
        $this->assertSame('menu', $catalog->getMessages()[0]['context']);
    }

    public function testAddFromFunctionUnknown(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown translation function `nope`.');

        (new MessageCatalog())->addFromFunction('nope', ['Hello']);
    }
}
