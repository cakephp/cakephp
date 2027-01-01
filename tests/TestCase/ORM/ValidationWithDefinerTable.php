<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\ORM;

use Cake\ORM\Table;
use Cake\Validation\Validator;

class ValidationWithDefinerTable extends Table
{
    public function validationForOtherStuff(Validator $validator): Validator
    {
        return $validator;
    }
}
