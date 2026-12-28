<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../vendor/autoload.php';

final class EnvReaderTest extends TestCase
{
    public function testMissingClusterOptionsKeepsDefaultBehavior(): void
    {
        self::assertSame('', $this->readClusterOptions(null));
    }

    public function testClusterOptionsAreReadUnchanged(): void
    {
        self::assertSame('gcache.size=16G;gcache.recover=yes', $this->readClusterOptions('gcache.size=16G;gcache.recover=yes'));
    }

    private function readClusterOptions(?string $options): string
    {
        $environment = [
            'MANTICORE_PORT' => '9306',
            'MANTICORE_BINARY_PORT' => '9312',
            'CLUSTER_NAME' => 'test',
            'INSTANCE_LABEL' => 'test',
            'WORKER_SERVICE' => 'worker',
            'REPLICATION_MODE' => 'multi-master',
            'AUTO_ADD_TABLES_IN_CLUSTER' => '1',
            'IS_BALANCER_ENABLED' => '1',
            'LOG_LEVEL' => 'INFO',
        ];
        $saved = [];
        foreach (array_keys($environment + ['CLUSTER_OPTIONS' => '']) as $key) {
            $saved[$key] = getenv($key);
        }

        try {
            foreach ($environment as $key => $value) {
                putenv("$key=$value");
            }
            if ($options === null) {
                putenv('CLUSTER_OPTIONS');
            } else {
                putenv('CLUSTER_OPTIONS='.$options);
            }
            include __DIR__.'/../env_reader.php';
            return $clusterOptions;
        } finally {
            foreach ($saved as $key => $value) {
                putenv($value === false ? $key : "$key=$value");
            }
        }
    }
}
