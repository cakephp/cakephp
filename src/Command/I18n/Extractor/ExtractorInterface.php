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
namespace Cake\Command\I18n\Extractor;

use Cake\Command\I18n\MessageCatalog;

/**
 * Extracts translatable messages from source files for the `i18n extract` command.
 *
 * Every extractor whose file patterns match a file is run for that file,
 * in the order the extractors are configured. Configure them using the
 * `I18n.extract.extractors` configure key:
 *
 * ```
 * Configure::write('I18n.extract.extractors', [
 *     ...I18nExtractCommand::DEFAULT_EXTRACTORS,
 *     MyTemplateExtractor::class,
 * ]);
 * ```
 */
interface ExtractorInterface
{
    /**
     * Get the file name glob patterns this extractor handles, e.g. `['*.twig']`.
     *
     * @return array<string>
     */
    public function getFilePatterns(): array;

    /**
     * Extract translatable messages from a file into the catalog.
     *
     * @param string $file Absolute path of the file being processed.
     * @param string $code The file contents.
     * @param \Cake\Command\I18n\MessageCatalog $catalog The catalog to add messages, marker errors and warnings to.
     */
    public function extract(string $file, string $code, MessageCatalog $catalog): void;
}
