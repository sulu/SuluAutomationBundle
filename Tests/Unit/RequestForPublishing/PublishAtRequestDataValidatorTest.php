<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AutomationBundle\Tests\Unit\RequestForPublishing;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtRequestDataValidator;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSubmittingEvent;
use Sulu\Content\Domain\Exception\InvalidWorkflowTransitionRequestDataException;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;

class PublishAtRequestDataValidatorTest extends TestCase
{
    public function testRefusesTheSwitchWithoutADate(): void
    {
        $this->expectException(InvalidWorkflowTransitionRequestDataException::class);
        $this->expectExceptionCode(InvalidWorkflowTransitionRequestDataException::EXCEPTION_CODE_INVALID_DATA);

        (new PublishAtRequestDataValidator())($this->createEvent(['publishAutomatically' => true, 'publishAt' => null]));
    }

    public function testRefusesTheSwitchWithAMissingOrEmptyDate(): void
    {
        $validator = new PublishAtRequestDataValidator();

        foreach ([['publishAutomatically' => true], ['publishAutomatically' => true, 'publishAt' => '']] as $data) {
            try {
                $validator($this->createEvent($data));
                $this->fail('A request without a date must be refused.');
            } catch (InvalidWorkflowTransitionRequestDataException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testRefusesADateThatCannotBeRead(): void
    {
        $this->expectException(InvalidWorkflowTransitionRequestDataException::class);

        (new PublishAtRequestDataValidator())($this->createEvent(['publishAutomatically' => true, 'publishAt' => 'next week maybe']));
    }

    public function testAcceptsTheSwitchWithADate(): void
    {
        $validator = new PublishAtRequestDataValidator(new \DateTimeImmutable('2026-11-24T09:00:00+00:00'));

        $validator($this->createEvent(['publishAutomatically' => true, 'publishAt' => '2026-12-01T10:00:00+00:00']));

        $this->addToAssertionCount(1);
    }

    public function testRefusesADateInThePast(): void
    {
        $this->expectException(InvalidWorkflowTransitionRequestDataException::class);
        $this->expectExceptionCode(InvalidWorkflowTransitionRequestDataException::EXCEPTION_CODE_INVALID_DATA);

        $validator = new PublishAtRequestDataValidator(new \DateTimeImmutable('2026-12-02T09:00:00+00:00'));
        $validator($this->createEvent(['publishAutomatically' => true, 'publishAt' => '2026-12-01T10:00:00+00:00']));
    }

    public function testRefusesTheMomentThatIsNow(): void
    {
        $this->expectException(InvalidWorkflowTransitionRequestDataException::class);

        $validator = new PublishAtRequestDataValidator(new \DateTimeImmutable('2026-12-01T10:00:00+00:00'));
        $validator($this->createEvent(['publishAutomatically' => true, 'publishAt' => '2026-12-01T10:00:00+00:00']));
    }

    public function testIgnoresAPastDateWhileTheSwitchIsOff(): void
    {
        $validator = new PublishAtRequestDataValidator(new \DateTimeImmutable('2026-12-02T09:00:00+00:00'));
        $validator($this->createEvent(['publishAutomatically' => false, 'publishAt' => '2026-12-01T10:00:00+00:00']));

        $this->addToAssertionCount(1);
    }

    /**
     * The form keeps a date that was filled in before the switch went off again.
     */
    public function testAcceptsARequestWithTheSwitchOff(): void
    {
        $validator = new PublishAtRequestDataValidator();
        $validator($this->createEvent(['publishAutomatically' => false, 'publishAt' => null]));
        $validator($this->createEvent([]));

        $this->addToAssertionCount(2);
    }

    public function testTellsTheRequesterWhichFieldToFix(): void
    {
        $validator = new PublishAtRequestDataValidator(new \DateTimeImmutable('2026-12-02T09:00:00+00:00'));

        $this->assertSame('sulu_automation.publish_at_required', $this->refusalKey($validator, ['publishAutomatically' => true]));
        $this->assertSame(
            'sulu_automation.publish_at_in_past',
            $this->refusalKey($validator, ['publishAutomatically' => true, 'publishAt' => '2026-12-01T10:00:00+00:00']),
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function refusalKey(PublishAtRequestDataValidator $validator, array $data): string
    {
        try {
            $validator($this->createEvent($data));
        } catch (InvalidWorkflowTransitionRequestDataException $exception) {
            return $exception->getMessageTranslations()[0]['key'];
        }

        $this->fail('The data must be refused.');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createEvent(array $data): WorkflowTransitionRequestSubmittingEvent
    {
        return new WorkflowTransitionRequestSubmittingEvent(
            new WorkflowTransitionRequest('pages', 'page-uuid', 'en', 'review'),
            $data,
        );
    }
}
