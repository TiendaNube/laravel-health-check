<?php namespace NpmWeb\LaravelHealthCheck\Tests;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\DirectoryListing;
use League\Flysystem\FilesystemOperator;
use NpmWeb\LaravelHealthCheck\Checks\FilesystemHealthCheck;

class FilesystemHealthCheckTest extends TestCase
{
    private function check($disk)
    {
        $check = new FilesystemHealthCheck;
        $check->setInstanceName($disk);
        return $check->check();
    }

    public function test_empty_reachable_disk_is_healthy()
    {
        Storage::fake('cdn');
        $this->assertTrue($this->check('cdn'));
    }

    public function test_reads_only_the_first_listing_entry()
    {
        $pulled = 0;
        $generator = (function () use (&$pulled) {
            for ($i = 0; $i < 100000; $i++) {
                $pulled++;
                yield $i;
            }
        })();
        $driver = $this->createMock(FilesystemOperator::class);
        $driver->expects($this->once())->method('listContents')->with('', false)
            ->willReturn(new DirectoryListing($generator));
        $disk = new \Illuminate\Filesystem\FilesystemAdapter($driver, $this->createMock(\League\Flysystem\FilesystemAdapter::class));
        Storage::set('big', $disk);

        $this->assertTrue($this->check('big'));
        $this->assertSame(1, $pulled);
    }

    public function test_unreachable_disk_fails()
    {
        $driver = $this->createMock(FilesystemOperator::class);
        $driver->method('listContents')->willThrowException(new \RuntimeException('down'));
        Storage::set('broken', new \Illuminate\Filesystem\FilesystemAdapter($driver, $this->createMock(\League\Flysystem\FilesystemAdapter::class)));
        $this->assertFalse($this->check('broken'));
    }
}
