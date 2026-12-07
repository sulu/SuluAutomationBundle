<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AutomationBundle\Tests\Application;

use Sulu\Content\Application\RequestWorkflow\Validator\RequestWorkflowValidatorInterface;
use Sulu\Content\Application\RequestWorkflow\Validator\ValidationContext;
use Sulu\Content\Application\RequestWorkflow\Validator\ValidationResult;

/**
 * A check of the request workflow which a test can let fail.
 */
final class SwitchableCheck implements RequestWorkflowValidatorInterface
{
    public static bool $refuses = false;

    public static function getKey(): string
    {
        return 'switchable';
    }

    public function check(ValidationContext $context): ValidationResult
    {
        return self::$refuses ? ValidationResult::reject() : ValidationResult::approve();
    }
}
