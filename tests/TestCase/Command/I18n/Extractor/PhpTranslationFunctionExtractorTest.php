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
namespace Cake\Test\TestCase\Command\I18n\Extractor;

use Cake\Command\I18n\Extractor\PhpTranslationFunctionExtractor;
use Cake\Command\I18n\Message;
use Cake\Command\I18n\MessageCatalog;
use Cake\TestSuite\TestCase;

class PhpTranslationFunctionExtractorTest extends TestCase
{
    public function testExtract(): void
    {
        $code = <<<'PHP'
            <?php
            echo __('Hello');
            echo __dn('admin', 'One "item"', 'Many items', $count);
            echo __x('menu', 'Open' . " it\n");
            echo __n('No plural');
            echo __($variable);
            PHP;
        $catalog = new MessageCatalog();
        $extractor = new PhpTranslationFunctionExtractor();
        $this->assertSame(['*.php'], $extractor->getFilePatterns());
        $extractor->extract('/app/test.php', $code, $catalog);

        $messages = $catalog->getMessages();
        $this->assertCount(3, $messages);
        $this->assertSame('Hello', $messages[0]->getMsgid());
        $this->assertSame(['/app/test.php' => [2]], $messages[0]->getReferences());
        $this->assertSame("Open it\n", $messages[1]->getMsgid());
        $this->assertSame('menu', $messages[1]->getContext());

        $admin = $catalog->getMessages('admin');
        $this->assertSame('One "item"', $admin[0]->getMsgid());
        $this->assertSame('Many items', $admin[0]->getPlural());

        $errors = $catalog->getErrors();
        $this->assertCount(2, $errors);
        $this->assertSame(
            ['marker' => '__', 'file' => '/app/test.php', 'line' => 6, 'content' => '$variable'],
            $errors[0],
        );
        $this->assertSame(
            ['marker' => '__n', 'file' => '/app/test.php', 'line' => 5, 'content' => "'No plural'"],
            $errors[1],
        );
    }

    /**
     * The extracted msgid has to be the string that is looked up at runtime.
     */
    public function testExtractDoubleQuotedEscapeSequences(): void
    {
        $code = <<<'PHP'
            <?php
            echo __("Loading\u{2026}");
            echo __("It\'s done");
            echo __("Path C:\data");
            echo __("Total: \$5 \"net\" \\n");
            echo __("Caf\xc3\xa9 \303\251");
            echo __("one\ttwo\nthree");
            PHP;
        $catalog = new MessageCatalog();
        new PhpTranslationFunctionExtractor()->extract('/app/test.php', $code, $catalog);

        $expected = [
            "Loading\u{2026}",
            'It\\\'s done',
            'Path C:\data',
            'Total: $5 "net" \n',
            "Caf\xc3\xa9 \303\251",
            "one\ttwo\nthree",
        ];
        $msgids = array_map(fn(Message $message): string => $message->getMsgid(), $catalog->getMessages());
        $this->assertSame($expected, $msgids);
    }

    public function testExtractCustomFunctions(): void
    {
        $code = "<?php\necho t('Hello');\necho __('Ignored');\n";
        $catalog = new MessageCatalog();
        new PhpTranslationFunctionExtractor(['t' => ['singular']])->extract('/app/test.php', $code, $catalog);

        $messages = $catalog->getMessages();
        $this->assertCount(1, $messages);
        $this->assertSame('Hello', $messages[0]->getMsgid());
    }

    public function testExtractWithoutCalls(): void
    {
        $catalog = new MessageCatalog();
        new PhpTranslationFunctionExtractor()->extract('/app/test.php', "<?php\necho 'hi';\n", $catalog);

        $this->assertSame([], $catalog->getMessages());
    }
}
