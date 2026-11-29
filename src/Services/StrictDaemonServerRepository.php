<?php

declare(strict_types=1);

namespace PelicanProvisioner\Services;

use App\Repositories\Daemon\DaemonServerRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * The panel's deletion service only stops on a ConnectionException. An HTTP error from the node would still remove the panel row, free the quota, and leave the server running. Turning that error into a ConnectionException makes the service stop, while a forced delete still goes through. A 404 means the node has nothing left to delete.
 *
 * Panel rc.4 added $keepBackups to delete(). PHP refuses to load an override with fewer parameters, which crashed the plugin, so the argument is accepted and passed on. An optional extra parameter is still a valid override of the older delete() without one. Only the arguments the caller gave are forwarded, because older panels take none and never pass one.
 */
final class StrictDaemonServerRepository extends DaemonServerRepository
{
    public function delete(bool $keepBackups = false): void
    {
        try {
            parent::delete(...func_get_args());
        } catch (RequestException $exception) {
            if ($exception->response->status() === 404) {
                return;
            }

            throw new ConnectionException($exception->getMessage(), $exception->getCode(), $exception);
        }
    }
}
