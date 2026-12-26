[![Total Downloads](https://img.shields.io/packagist/dt/cakephp/validation.svg?style=flat-square)](https://packagist.org/packages/cakephp/validation)
[![License](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE.txt)

# CakePHP Validation Library

The validation library in CakePHP provides features to build validators that can validate arbitrary
arrays of data with ease.

## Usage

Validator objects define the rules that apply to a set of fields. Validator objects contain a mapping between
fields and validation sets. Creating a validator is simple:

```php
use Cake\Validation\Validator;

$validator = new Validator();
$validator
    ->requirePresence('email')
    ->add('email', 'validFormat', [
        'rule' => 'email',
        'message' => 'E-mail must be valid'
    ])
    ->requirePresence('name')
    ->notEmptyString('name', 'We need your name.')
    ->requirePresence('comment')
    ->notEmptyString('comment', 'You need to give a comment.');

$errors = $validator->validate($_POST);
if ($errors) {
    // display errors.
}
```

## Property validation attributes

Declare input rules on an entity, form, or data transfer object's properties. Import
the rules in a form or table's validation method:

```php
use Cake\ORM\Entity;
use Cake\Validation\Attribute as Validate;
use Cake\Validation\Enum\When;
use Cake\Validation\Validator;

class Contact extends Entity
{
    #[Validate\RequirePresence(when: When::Create)]
    #[Validate\NotEmptyString]
    #[Validate\Email]
    #[Validate\MaxLength(254)]
    public protected(set) string $email;
}

// In the form:
public function validationDefault(Validator $validator): Validator
{
    return $validator->addFrom(Contact::class, fields: ['email']);
}
```

Omit `fields` to import all annotated instance properties. Each property name
becomes an input field name. The validator reads the attributes from the class and
checks the submitted array using the usual rules and error messages.

Inside a table's validation method, pass the table's configured entity class.

```php
return $validator->addFrom($this->getEntityClass(), fields: ['email']);
```

Redeclaring a property replaces its validation attributes by default. Add
`#[Validate\Inherit]` to keep the parent's rules for that property. For example,
`StaffContact` keeps the email checks from `Contact` and adds a domain restriction.

```php
class StaffContact extends Contact
{
    #[Validate\Inherit]
    #[Validate\Regex('/@example\.com$/i')]
    public protected(set) string $email;
}

$validator->addFrom(StaffContact::class);
```

`addFrom()` follows the property's declarations up to and including the first one
without `#[Validate\Inherit]`, then applies their attributes from parent to child.
Duplicate rule names on the same field still raise an exception.

Use the named attributes for built-in rules and `Rule` for custom rules.
`Rule` accepts named arguments for `rule`, `when`, `message`, `provider`, `pass`,
and `last`. Use a `When` case for a create or update condition. The `rule` and `when`
arguments also accept static closures and first-class callables. A `when` callback
receives the validation context and returns a boolean.

```php
#[Validate\Rule(
    'available',
    rule: self::isAvailable(...),
    when: When::Create,
    message: 'This username is already in use.',
)]
public string $username;
```

Use `#[Validate\Nested(Address::class)]` for a nested input array or
`#[Validate\NestedMany(Address::class)]` for a list of input arrays. Both also accept
a configured `Validator` object for a field that needs its own validator.

The class-name form creates a child validator on demand and copies the parent's
rule providers before loading the nested class's attributes. Override
`createNestedValidator()` in a `Validator` subclass to pass application settings
to a fresh child validator. An `AppValidator` can pass its configured email
message to the child.

```php
protected function createNestedValidator(): Validator
{
    return new self($this->emailMessage);
}
```

To add your own attribute, implement
`Cake\Validation\Attribute\ValidationAttributeInterface`.

Use `When` with fluent validator methods too, for example
`$validator->requirePresence('email', when: When::Create)`. The named argument and
per-field option also accept `mode` as an alias for `when`.

Use `When::Create` and `When::Update` in place of `Validator::WHEN_CREATE`,
`Validator::WHEN_UPDATE`, or the corresponding timing strings when upgrading.

## Documentation

Please make sure you check the [official documentation](https://book.cakephp.org/5/en/core-libraries/validation.html)
