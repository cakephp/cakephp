<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\ORM;

use Cake\ORM\Table;
use Cake\Validation\Validator;

class ValidationWithBadDefinerTable extends Table
{
    public function validationBad(Validator $validator): string
    {
        return '';
    }
}
