[![Total Downloads](https://img.shields.io/packagist/dt/cakephp/database.svg?style=flat-square)](https://packagist.org/packages/cakephp/database)
[![License](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE.txt)

# A flexible and lightweight Database Library for PHP

This library abstracts and provides help with most aspects of dealing with relational
databases such as keeping connections to the server, building queries,
preventing SQL injections, inspecting and altering schemas, and with debugging and
profiling queries sent to the database.

It adopts the API from the native PDO extension in PHP for familiarity, but solves many of the
inconsistencies PDO has, while also providing several features that extend PDO's capabilities.

A distinguishing factor of this library when compared to similar database connection packages,
is that it takes the concept of "data types" to its core. It lets you work with complex PHP objects
or structures that can be passed as query conditions or to be inserted in the database.

The typing system will intelligently convert the PHP structures when passing them to the database, and
convert them back when retrieving.


## Connecting to the database

This library is able to work with the following databases:

* MySQL
* Postgres
* SQLite
* Microsoft SQL Server (2008 and above)

The first thing you need to do when using this library is create a connection object.
Before performing any operations with the connection, you need to specify a driver
to use:

```php
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Database\Driver\Sqlite;

$connection = new Connection([
	'driver' => Mysql::class,
	'database' => 'test',
	'username' => 'root',
	'password' => 'secret',
]);

$connection2 = new Connection([
	'driver' => Sqlite::class,
	'database' => '/path/to/file.db'
]);
```

Drivers are classes responsible for actually executing the commands to the database and
correctly building the SQL according to the database specific dialect.

### Connection options

This is a list of possible options that can be passed when creating a connection:

* `driver`: Driver class name
* `persistent`: Creates a persistent connection
* `host`: The server host
* `database`: The database name
* `username`: Login credential
* `password`: Connection secret
* `encoding`: The connection encoding (or charset)
* `timezone`: The connection timezone or time offset

## Using connections

After creating a connection, you can immediately interact with the database. You can choose
either to use the shorthand methods `execute()`, `insert()`, `update()`, `delete()` or use
one of `selectQuery()`, `updateQuery()`, `insertQuery()` or `deleteQuery()`
to get a query builder for particular type of query.

The easiest way of executing queries is by using the `execute()` method, it will return a
`Cake\Database\StatementInterface` that you can use to get the data back:

```php
$statement = $connection->execute('SELECT * FROM articles');

while($row = $statement->fetch(\PDO::FETCH_ASSOC)) {
	echo $row['title'] . PHP_EOL;
}
```
Binding values to parametrized arguments is also possible with the execute function:

```php
$statement = $connection->execute('SELECT * FROM articles WHERE id = :id', ['id' => 1], ['id' => 'integer']);
$results = $statement->fetch(\PDO::FETCH_ASSOC);
```

The third parameter is the types the passed values should be converted to when passed to the database. If
no types are passed, all arguments will be interpreted as a string.

Alternatively you can construct a statement manually and then fetch rows from it:

```php
$statement = $connection->getDriver()->prepare('SELECT * from articles WHERE id != :id');
$statement->bind(['id' => 1], ['id' => 'integer']);
$statement->execute();
$results = $statement->fetchAll(\PDO::FETCH_ASSOC);
```

The default types that are understood by this library and can be passed to the `bind()` function or to `execute()`
are:

* biginteger
* binary
* date
* float
* decimal
* integer
* time
* datetime
* timestamp
* uuid

More types can be added dynamically in a bit.

Statements can be reused by binding new values to the parameters in the query:

```php
$statement = $connection->getDriver()->prepare('SELECT * from articles WHERE id = :id');
$statement->bind(['id' => 1], ['id' => 'integer']);
$statement->execute();
$results = $statement->fetchAll(\PDO::FETCH_ASSOC);

$statement->bind(['id' => 2], ['id' => 'integer']);
$statement->execute();
$results = $statement->fetchAll(\PDO::FETCH_ASSOC);
```

### Updating Rows

Updating can be done using the `update()` function in the connection object. In the following
example we will update the title of the article with id = 1:

```php
$connection->update('articles', ['title' => 'New title'], ['id' => 1]);
```

The concept of data types is central to this library, so you can use the last parameter of the function
to specify what types should be used:

```php
$connection->update(
	'articles',
	['title' => 'New title'],
	[['created' => greaterThanOrEquals(new DateTime('-3 day'))], ['created' => lessThan(new DateTime('now'))]],
	['created' => 'datetime']
);
```

The example above will execute the following SQL:

```sql
UPDATE articles SET title = 'New Title' WHERE created >= '2014-10-10 00:00:00' AND created < '2014-10-13 00:00:00';
```

More on creating complex where conditions or more complex update queries later.

### Deleting Rows

Similarly, the `delete()` method is used to delete rows from the database:

```php
$connection->delete('articles', ['created' => lessThan(DateTime('now'))], ['created' => 'date']);
```

Will generate the following SQL

```sql
DELETE FROM articles where created < '2014-10-10'
```

### Inserting Rows

Rows can be inserted using the `insert()` method:

```php
$connection->insert(
	'articles',
	['title' => 'My Title', 'body' => 'Some paragraph', 'created' => new DateTime()],
	['created' => 'datetime']
);
```

More complex updates, deletes and insert queries can be generated using the `Query` class.

## Query Builder

One of the goals of this library is to allow the generation of both simple and complex queries with
ease. The query builder can be accessed by getting a new instance of a query:

```php
$query = $connection->selectQuery();
```

### Selecting Fields

Adding fields to the `SELECT` clause:

```php
$query->select(['id', 'title', 'body']);

// Results in SELECT id AS pk, title AS aliased_title, body ...
$query->select(['pk' => 'id', 'aliased_title' => 'title', 'body']);

// Use a closure
$query->select(function ($query) {
	return ['id', 'title', 'body'];
});
```

### Where Conditions

Generating conditions with namespaced predicates:

```php
use function Cake\Database\Expression\{between, comparison, equals, greaterThan, greaterThanOrEquals, lessThan, like};

// WHERE id = 1
$query->where(['id' => 1]);

// WHERE id > 1
$query->where(['id' => greaterThan(1)]);

// WHERE id BETWEEN 1 AND 100
$query->where(['id' => between(1, 100)]);
```

Predicate functions supply the operator while the array key supplies the field.
They infer binding types from the query; an explicit type such as
`between($start, $end, 'datetime')` takes precedence. Values are bound as data.
Field expressions and the operator passed to `comparison()` remain trusted SQL.

Adding multiple conditions is easy as well:

```php
$query->where(['id' => greaterThan(1)])->andWhere(['title' => 'My Title']);

// Equivalent to
$query->where(['id' => greaterThan(1), 'title' => 'My title']);
```

It is possible to generate `OR` conditions as well

```php
$query->where(['OR' => ['id' => greaterThan(1), 'title' => 'My title']]);
```

For even more complex conditions you can use closures and expression objects:

```php
$query->where(function (ExpressionInterface $exp) {
        return $exp
            ->equals('author_id', 2)
            ->equals('published', true)
            ->notEquals('spam', true)
            ->greaterThan('view_count', 10);
    });
```

Which results in:

```sql
SELECT * FROM articles
WHERE
	author_id = 2
	AND published = 1
	AND spam != 1
	AND view_count > 10
```

Combining expressions is also possible:

```php
$query->where(function (ExpressionInterface $exp) {
        $orConditions = $exp->or(['author_id' => 2])
            ->equals('author_id', 5);
        return $exp
            ->not($orConditions)
            ->lessThanOrEquals('view_count', 10);
    });
```

That generates:

```sql
SELECT *
FROM articles
WHERE
	NOT (author_id = 2 OR author_id = 5)
	AND view_count <= 10
```

When using the expression objects you can use the following methods to create conditions:

* `equals()` Creates an equality condition.
* `notEquals()` Create an inequality condition
* `like()` Create a condition using the LIKE operator.
* `notLike()` Create a negated LIKE condition.
* `in()` Create a condition using IN.
* `notIn()` Create a negated condition using IN.
* `greaterThan()` Create a > condition.
* `greaterThanOrEquals()` Create a >= condition.
* `lessThan()` Create a < condition.
* `lessThanOrEquals()` Create a <= condition.
* `isNull()` Create an IS NULL condition.
* `isNotNull()` Create a negated IS NULL condition.

### Aggregates and SQL Functions

```php
// Results in SELECT COUNT(*) count FROM ...
$query->select(['count' => $query->func()->count('*')]);
```

A number of commonly used functions can be created with the func() method:

* `sum()` Calculate a sum. The arguments will be treated as literal values.
* `avg()` Calculate an average. The arguments will be treated as literal values.
* `min()` Calculate the min of a column. The arguments will be treated as literal values.
* `max()` Calculate the max of a column. The arguments will be treated as literal values.
* `count()` Calculate the count. The arguments will be treated as literal values.
* `concat()` Concatenate two values together. The arguments are treated as bound parameters unless marked as literal.
* `coalesce()` Coalesce values. The arguments are treated as bound parameters unless marked as literal.
* `dateDiff()` Get the difference between two dates/times. The arguments are treated as bound parameters unless marked as literal.
* `now()` Take either 'time' or 'date' as an argument allowing you to get either the current time, or current date.

When providing arguments for SQL functions, there are two kinds of parameters you can use, literal arguments and bound parameters. Literal
parameters allow you to reference columns or other SQL literals. Bound parameters can be used to safely add user data to SQL functions.
For example:

```php
$concat = $query->func()->concat([
    'title' => 'literal',
    ' NEW'
]);
$query->select(['title' => $concat]);
```

The above generates:

```sql
SELECT CONCAT(title, :c0) ...;
```

### Other SQL Clauses

Read of all other SQL clauses that the builder is capable of generating in the [official API docs](https://api.cakephp.org/4.x/class-Cake.Database.Query.html)

### Getting Results out of a Query

Once you’ve made your query, you’ll want to retrieve rows from it. There are a few ways of doing this:

```php
// Iterate the query
foreach ($query as $row) {
    // Do stuff.
}

// Get the statement and fetch all results
$results = $query->execute()->fetchAll(\PDO::FETCH_ASSOC);
```

## Official API

You can read the official [official API docs](https://api.cakephp.org/5.x/namespace-Cake.Database.html) to learn more of what this library
has to offer.
