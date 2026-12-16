<?php

declare(strict_types=1);

namespace Butler\Service\Logging;

use Butler\Audit\Facades\Auditor;
use Gelf\Publisher;
use Gelf\Transport\IgnoreErrorTransportWrapper;
use Gelf\Transport\UdpTransport;
use Monolog\Formatter\GelfMessageFormatter;
use Monolog\Handler\GelfHandler;
use Monolog\Logger;
use Monolog\LogRecord;
use Throwable;

/**
 * @codeCoverageIgnore
 */
class GraylogLoggerFactory
{
    public function __invoke(array $config): Logger
    {
        $transport = new IgnoreErrorTransportWrapper(
            app()->makeWith(UdpTransport::class, ['host' => $config['host'], 'port' => $config['port']])
        );

        $handler = new GelfHandler(new Publisher($transport));

        $handler
            ->setFormatter(new GelfMessageFormatter())
            ->pushProcessor(function ($record) use ($config) {
                $record['extra'][$config['name_key']] = $config['name'];
                $record['extra']['trace_id'] = Auditor::correlationId();

                return $record;
            })
            ->pushProcessor($this->replaceEmptyMessage(...));

        return new Logger('', [$handler]);
    }

    private function replaceEmptyMessage(LogRecord $record): LogRecord
    {
        if ($record->message !== '') {
            return $record;
        }

        $exception = $record->context['exception'] ?? null;

        return $record->with(
            message: $exception instanceof Throwable ? $exception::class : '(empty message)',
        );
    }
}
