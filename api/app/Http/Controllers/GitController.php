<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;

class GitController extends Controller
{
    protected function repoRoot(): string
    {
        $parent = dirname(base_path());

        return is_dir($parent.'/.git') ? $parent : base_path();
    }

    protected function runGit(array $args): string
    {
        $process = new Process(array_merge(['git'], $args), $this->repoRoot());
        $process->setTimeout(60);
        $process->run();

        return trim($process->getOutput().($process->getErrorOutput() ? "\n".$process->getErrorOutput() : ''));
    }

    public function info(): JsonResponse
    {
        $root = $this->repoRoot();
        $hasGit = is_dir($root.'/.git');

        return response()->json([
            'initialized' => $hasGit,
            'branch' => $hasGit ? $this->runGit(['rev-parse', '--abbrev-ref', 'HEAD']) : 'uninitialized',
            'commit' => $hasGit ? $this->runGit(['log', '-1', '--pretty=format:%h — %s (%cr)']) : 'No commits yet',
            'remote' => $hasGit ? $this->runGit(['remote', 'get-url', 'origin']) : '',
            'status' => $hasGit ? ($this->runGit(['status', '--short']) ?: 'Clean working tree') : 'Not a git repo',
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'timezone' => config('app.timezone'),
        ]);
    }

    public function update(): JsonResponse
    {
        $logs = [];
        $logs[] = '$ git pull origin main';
        $logs[] = $this->runGit(['pull', 'origin', 'main']);

        $logs[] = "\n$ php artisan migrate --force";
        Artisan::call('migrate', ['--force' => true]);
        $logs[] = trim(Artisan::output());

        $logs[] = "\n$ php artisan optimize:clear";
        Artisan::call('optimize:clear');
        $logs[] = trim(Artisan::output());

        return response()->json([
            'success' => true,
            'output' => implode("\n", array_filter($logs)),
        ]);
    }
}
