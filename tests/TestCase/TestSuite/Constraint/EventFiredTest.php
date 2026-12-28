<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\TestSuite\Constraint;

use Cake\Event\Event;
use Cake\Event\EventList;
use Cake\Event\EventManager;
use Cake\TestSuite\Constraint\EventFired;
use Cake\TestSuite\TestCase;

/**
 * EventFired Test
 */
final class EventFiredTest extends TestCase
{
    /**
     * tests EventFired constraint
     */
    public function testMatches(): void
    {
        $manager = EventManager::instance();
        $manager->setEventList(new EventList());
        $manager->trackEvents(true);

        $myEvent = new Event('my.event', $this, []);
        $myOtherEvent = new Event('my.other.event', $this, []);

        $manager->getEventList()->add($myEvent);
        $manager->getEventList()->add($myOtherEvent);

        $constraint = new EventFired($manager);

        $this->assertTrue($constraint->evaluate('my.event', '', true));
        $this->assertTrue($constraint->evaluate('my.other.event', '', true));
        $this->assertFalse($constraint->evaluate('event.not.fired', '', true));
    }
}
