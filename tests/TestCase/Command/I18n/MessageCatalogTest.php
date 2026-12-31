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
namespace Cake\Test\TestCase\Command\I18n;

use Cake\Command\I18n\MessageCatalog;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;

class MessageCatalogTest extends TestCase
{
    public function testAdd(): void
    {
        $catalog = new MessageCatalog();
        $catalog->add('default', 'Hello', file: '/app/a.php', line: 3);
        $catalog->add('default', 'Hello', file: '/app/a.php', line: 3);
        $catalog->add('default', 'Hello', file: '/app/b.php', line: 7);
        $catalog->add('admin', 'One', 'Many', 'ctx', '/app/c.php', 12);
        $catalog->add('default', 'Hello', context: 'greeting');

        $this->assertSame(['default', 'admin'], $catalog->getDomains());

        $messages = $catalog->getMessages();
        $this->assertCount(3, $messages);
        $this->assertSame('Hello', $messages[0]->getMsgid());
        $this->assertNull($messages[0]->getContext());
        $this->assertSame(['/app/a.php' => [3], '/app/b.php' => [7]], $messages[0]->getReferences());
        $this->assertSame('greeting', $messages[1]->getContext());
        $this->assertSame([], $messages[1]->getReferences());

        $admin = $catalog->getMessages('admin');
        $this->assertCount(1, $admin);
        $this->assertSame('admin', $admin[0]->getDomain());
        $this->assertSame('Many', $admin[0]->getPlural());
        $this->assertSame('ctx', $admin[0]->getContext());
        $this->assertSame([], $catalog->getMessages('missing'));
    }

    public function testAddSetsPluralOfExistingMessage(): void
    {
        $catalog = new MessageCatalog();
        $catalog->add('default', 'One');
        $message = $catalog->add('default', 'One', 'Many');
        $catalog->add('default', 'One');

        $this->assertSame('Many', $message->getPlural());
        $this->assertCount(1, $catalog->getMessages());
    }

    public function testAddFromFunction(): void
    {
        $catalog = new MessageCatalog();

        $this->assertTrue($catalog->addFromFunction('__', ['Hello'], '/app/a.php', 1));
        $this->assertTrue($catalog->addFromFunction(
            '__dxn',
            ['admin', 'ctx', 'One', 'Many', 'ignored'],
            '/app/a.php',
            2,
        ));

        [$hello, $one] = $catalog->getMessages();
        $this->assertSame(['default', 'Hello', null, null], [
            $hello->getDomain(),
            $hello->getMsgid(),
            $hello->getPlural(),
            $hello->getContext(),
        ]);
        $this->assertSame(['admin', 'One', 'Many', 'ctx'], [
            $one->getDomain(),
            $one->getMsgid(),
            $one->getPlural(),
            $one->getContext(),
        ]);
        $this->assertSame(['/app/a.php' => [2]], $one->getReferences());
    }

    public function testAddFromFunctionMissingArguments(): void
    {
        $catalog = new MessageCatalog();

        $this->assertFalse($catalog->addFromFunction('__d', ['admin'], '/app/file.twig', 3));
        $this->assertSame([], $catalog->getMessages());
        $this->assertSame(
            [
                ['marker' => '__d', 'file' => '/app/file.twig', 'line' => 3, 'content' => 'admin'],
            ],
            $catalog->getErrors(),
        );
    }

    public function testAddFromFunctionCustomMap(): void
    {
        $catalog = new MessageCatalog();
        $functions = ['t' => ['singular'], 'tc' => ['context', 'singular']];

        $this->assertTrue($catalog->addFromFunction('tc', ['menu', 'Open'], '/app/a.php', functions: $functions));
        $this->assertSame('menu', $catalog->getMessages()[0]->getContext());
    }

    public function testAddFromFunctionUnknown(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown translation function `nope`.');

        new MessageCatalog()->addFromFunction('nope', ['Hello'], '/app/a.php');
    }

    public function testWarnings(): void
    {
        $catalog = new MessageCatalog();
        $catalog->addWarning('Careful');

        $this->assertSame(['Careful'], $catalog->getWarnings());
    }
}
