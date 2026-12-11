<?php namespace NpmWeb\LaravelHealthCheck;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Manager;
use NpmWeb\LaravelHealthCheck\Checks\HealthCheckInterface;
use NpmWeb\LaravelHealthCheck\Checks\DatabaseHealthCheck;
use NpmWeb\LaravelHealthCheck\Checks\FilesystemHealthCheck;
use NpmWeb\LaravelHealthCheck\Checks\FlysystemHealthCheck;
use NpmWeb\LaravelHealthCheck\Checks\FrameworkHealthCheck;
use NpmWeb\LaravelHealthCheck\Checks\MailHealthCheck;
use NpmWeb\LaravelHealthCheck\Checks\WebServiceHealthCheck;

class HealthCheckManager extends Manager {

    static $packageName = 'laravel-health-check';
    protected $config;
    private $checks = null;

    public function __construct(Container $app)
    {
        parent::__construct($app);
        $this->config = config( self::$packageName . '.checks');
    }

    /**
     * instantiates each check defined in the config file
     *
     * @return array of HealthCheckInterface instances
     */
    public function configuredChecks() {
        if ($this->checks === null) {
            $this->checks = [];
            foreach ($this->checkDefinitions() as $definition) {
                $this->checks[] = $this->buildCheck($definition);
            }
        }
        return $this->checks;
    }

    /**
     * Names of the configured checks, without instantiating any of them.
     *
     * @return string[]
     */
    public function configuredCheckNames() {
        return array_map(function ($definition) {
            return $definition['name'];
        }, $this->checkDefinitions());
    }

    /**
     * Instantiates only the check with the given name.
     *
     * @param  string  $name
     * @return HealthCheckInterface|null  null when no check has that name
     */
    public function configuredCheck($name) {
        foreach ($this->checkDefinitions() as $definition) {
            if ($definition['name'] === $name) {
                return $this->buildCheck($definition);
            }
        }
        return null;
    }

    /**
     * Runs a check, reusing its result for `cache_ttl` seconds so that the
     * number of real backend operations does not follow the request rate.
     * Concurrent callers wait on a lock instead of all running the check.
     *
     * @param  HealthCheckInterface  $check
     * @return bool
     */
    public function runCheck(HealthCheckInterface $check) {
        $ttl = (int) (config(self::$packageName.'.cache_ttl', 30));
        if ($ttl <= 0) {
            return $this->safeCheck($check);
        }

        $key = self::$packageName.':result:'.$check->getName();
        try {
            $cached = Cache::get($key);
            if ($cached !== null) {
                return (bool) $cached;
            }
            return (bool) Cache::lock($key.':lock', $this->lockSeconds($check))->block(10, function () use ($check, $key, $ttl) {
                $cached = Cache::get($key);
                if ($cached !== null) {
                    return (bool) $cached;
                }
                $result = $this->safeCheck($check);
                Cache::put($key, $result ? 1 : 0, $ttl);
                return $result;
            });
        } catch (\Throwable $e) {
            // No usable cache or lock: report the check as failed rather than
            // running it unbounded.
            Log::error(__METHOD__.':: cannot reuse result for '.$check->getName().': '.get_class($e));
            return false;
        }
    }

    /**
     * Lock lease for a check run. It must outlast the run, or a second caller
     * could take the expired lock and run the check again in parallel. Checks
     * that enforce their own time bound get a lease longer than that bound;
     * the others get `lock_seconds` (default 60).
     */
    protected function lockSeconds(HealthCheckInterface $check) {
        $seconds = (int) config(self::$packageName.'.lock_seconds', 60);
        if (method_exists($check, 'maxDuration') && $check->maxDuration() !== null) {
            $seconds = max($seconds, (int) ceil($check->maxDuration()) + 5);
        }
        return max(1, $seconds);
    }

    protected function safeCheck(HealthCheckInterface $check) {
        try {
            return (bool) $check->check();
        } catch (\Throwable $e) {
            Log::error(__METHOD__.':: check '.$check->getName().' failed: '.get_class($e));
            return false;
        }
    }

    /**
     * Flattens the config into one entry per check instance.
     *
     * @return array of ['driver' => string, 'config' => mixed, 'instance' => string|null, 'name' => string]
     */
    protected function checkDefinitions() {
        $definitions = [];
        foreach ((array) $this->config as $driver => $checkConfig) {
            // check if multiple or just one
            if (is_array($checkConfig)) {
                foreach ($checkConfig as $key => $config) {
                    $instance = is_string($key) ? $key : $config;
                    $definitions[] = [
                        'driver' => $driver,
                        'config' => $config,
                        'instance' => $instance,
                        'name' => $driver.($instance == 'default' ? '' : '.'.$instance),
                    ];
                }
            } else {
                $definitions[] = [
                    'driver' => $driver,
                    'config' => $checkConfig,
                    'instance' => null,
                    'name' => $driver,
                ];
            }
        }
        return $definitions;
    }

    protected function buildCheck(array $definition) {
        $instance = $this->createInstance($definition['driver'], $definition['config']);
        if ($definition['instance'] !== null) {
            $instance->setInstanceName($definition['instance']);
        }
        return $instance;
    }

    /**
     * Create a new instance of the driver
     *
     * @param  string  $driver
     * @param  mixed   $config
     * @return mixed
     */
    public function createInstance($driver, $config = false)
    {
        // use createDriver() because driver() only creates on instance
        $reference = $this->createDriver($driver);

        // any other setup needed
        if ($config) {
            $reference->configure($config);
        }

        return $reference;
    }

    /**
     * Create an instance of the database driver.
     *
     * @return \NpmWeb\LaravelHealthCheck\Checks\HealthCheckInterface
     */
    public function createDatabaseDriver()
    {
        return new DatabaseHealthCheck;
    }

    /**
     * Create an instance of the filesystem driver.
     *
     * @return \NpmWeb\LaravelHealthCheck\Checks\HealthCheckInterface
     */
    public function createFilesystemDriver()
    {
        return new FilesystemHealthCheck;
    }

    /**
     * Create an instance of the flysystem driver.
     *
     * @return \NpmWeb\LaravelHealthCheck\Checks\HealthCheckInterface
     */
    public function createFlysystemDriver()
    {
        return new FlysystemHealthCheck;
    }

    /**
     * Create an instance of the framework driver.
     *
     * @return \NpmWeb\LaravelHealthCheck\Checks\HealthCheckInterface
     */
    public function createFrameworkDriver()
    {
        return new FrameworkHealthCheck;
    }

    /**
     * Create an instance of the mail queue driver.
     *
     * @return \NpmWeb\LaravelHealthCheck\Checks\HealthCheckInterface
     */
    public function createMailDriver()
    {
        return new MailHealthCheck;
    }

    /**
     * Create an instance of the web service driver.
     *
     * @return \NpmWeb\LaravelHealthCheck\Checks\HealthCheckInterface
     */
    public function createWebserviceDriver()
    {
        return new WebServiceHealthCheck;
    }


    /**
     * Get the default authentication driver name.
     *
     * @return string
     */
    public function getDefaultDriver()
    {
        $driver = $this->config[self::$packageName.'::driver'];
        return $driver;
    }

    /**
     * Set the default authentication driver name.
     *
     * @param  string  $name
     * @return void
     */
    public function setDefaultDriver($name)
    {
        $this->app['config']->set(self::$packageName.'::driver', $name);
    }

}
