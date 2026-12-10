<?php

namespace Sendportal\Base\Traits;

use Aws\Exception\AwsException;
use Closure;

trait ThrottlesSending
{
    protected function throttleSending(Closure $closure)
    {
        $attempt = 0;
        $lastException = null;

        while ($attempt < 10) {
            try {
                $attempt++;

                return $closure();
            } catch (AwsException $e) {
                // SES v1 and v2 both report the per-second cap as "Maximum sending rate exceeded."
                // The daily quota ("Daily message quota exceeded.") must not be retried.
                if (! $this->isSendingRateExceeded($e)) {
                    throw $e;
                }

                $lastException = $e;
                $sleepDuration = $this->resolveSleepDuration($attempt);

                info("Maximum send rate exceeded. Sleeping for {$sleepDuration}");

                usleep($sleepDuration);
            }
        }

        throw $lastException;
    }

    protected function isSendingRateExceeded(AwsException $e): bool
    {
        $needle = 'Maximum sending rate exceeded';

        return str_contains((string) $e->getAwsErrorMessage(), $needle)
            || str_contains($e->getMessage(), $needle);
    }

    protected function resolveSleepDuration(int $attempt = 1, int $minSleepMilliseconds = 10, int $maxSleepMilliseconds = 5000): int
    {
        $sleepDuration = $minSleepMilliseconds * ($attempt ** 2);

        // usleep() uses microseconds rather than milliseconds
        $sleepDuration *= 1000;
        $maxSleepMilliseconds *= 1000;

        return min($sleepDuration, $maxSleepMilliseconds);
    }
}
