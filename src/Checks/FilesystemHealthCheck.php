<?php namespace NpmWeb\LaravelHealthCheck\Checks;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

/**
 * configuration is the disk name(s) configured in filesystems config file
 *
 * The check proves the disk is reachable and readable by asking for the first
 * entry of a non-recursive root listing. It never reads more than that, so its
 * cost does not grow with the number of files on the disk. An empty disk that
 * answers is healthy.
 */
class FilesystemHealthCheck extends AbstractHealthCheck {

    public function getType() {
        return 'filesystem';
    }

    public function check() {
        try {
            $driver = Storage::disk( $this->getInstanceName() )->getDriver();
            foreach ($driver->listContents('', false) as $entry) {
                break;
            }
            return true;
        } catch( \Throwable $e ) {
            Log::error('Exception listing disk '.$this->getInstanceName().': '.get_class($e).': '.$e->getMessage());
            return false;
        }
    }

}
