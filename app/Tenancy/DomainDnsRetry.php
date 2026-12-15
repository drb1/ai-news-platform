<?php
namespace App\Tenancy;

/** Retry missing responses or transport failures, never contradictory DNS answers. */
final class DomainDnsRetry
{
    public static function query(string $name, int $type, ?callable $resolver = null, bool $retryEmpty = true): array|false
    {
        $injected = $resolver !== null;
        $resolver ??= static fn (string $name, int $type) => @dns_get_record($name, $type);
        $last = false;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $last = $resolver($name, $type);
            if (is_array($last) && ($last !== [] || !$retryEmpty)) {
                return $last;
            }
            if (!$injected && $attempt < 2) {
                usleep(150000 * ($attempt + 1));
            }
        }
        return is_array($last) ? $last : false;
    }
}
