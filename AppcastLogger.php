<?php

class AppcastLogger
{
    public int $level;
    protected string $logfile;

    const DISABLE = 0;
    const ERROR   = 1;
    const WARN    = 2;
    const INFO    = 3;
    const DEBUG   = 4;

    public function __construct(array $options = [])
    {
        $options = array_merge([
            "level"  => 3,
            "prefix" => "appcast",
            "path"   => "logs"
        ], $options);

        $this->level   = $options["level"];
        $this->logfile = $options["path"] . '/' . $options["prefix"] . '-' . date("Y-m") . '.log';
    }

	/** @SuppressWarnings("PHPMD.Superglobals") */
    private function logLine(string|array|object $msg, string $level = 'LOG'): void
    {
        if (!is_string($msg)) {
            $msg = json_encode($msg);
        }
        $logline = date(DATE_RFC2822) . " ({$_SERVER['REMOTE_ADDR']}) $level :: $msg\n";
        error_log($logline, 3, $this->logfile);
    }

    public function error(string|array|object $msg, string $label = 'ERROR'): void
    {
        if ($this->level >= self::ERROR) {
            $this->logLine($msg, $label);
        }
    }

    public function warn(string|array|object $msg, string $label = 'WARN'): void
    {
        if ($this->level >= self::WARN) {
            $this->logLine($msg, $label);
        }
    }

    public function info(string|array|object $msg, string $label = 'INFO'): void
    {
        if ($this->level >= self::INFO) {
            $this->logLine($msg, $label);
        }
    }

    public function debug(string|array|object $msg, string $label = 'DEBUG'): void
    {
        if ($this->level >= self::DEBUG) {
            $this->logLine($msg, $label);
        }
    }
}
