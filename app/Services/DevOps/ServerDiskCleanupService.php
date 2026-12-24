<?php
namespace App\Services\DevOps;

class ServerDiskCleanupService
{
    protected string $base = '/var/www';

    public function scan(string $mode = '1d'): array
    {
        $items = [];
        if (!is_dir($this->base)) return $items;
        $cutoff = $this->cutoff($mode);
        foreach (scandir($this->base) as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            if (!str_contains($entry, '.backup') && !str_contains($entry, 'backup-')) continue;
            $path = $this->base . '/' . $entry;
            if (!is_dir($path)) continue;
            $mtime = @filemtime($path) ?: 0;
            if ($mtime > $cutoff) continue;
            $size = $this->dirSize($path);
            $items[] = ['path'=>$path,'name'=>$entry,'mtime'=>$mtime,'size'=>$size,'size_human'=>$this->human($size)];
        }
        return $items;
    }

    public function cleanup(string $mode, bool $dryRun = true): array
    {
        $items = $this->scan($mode);
        $paths = array_column($items,'path');
        $bytes = array_sum(array_column($items,'size'));
        $result = ['deleted_count'=>0,'freed_bytes'=>0,'deleted_paths'=>[],'errors'=>[],'dry_run'=>$dryRun,'candidates'=>$paths];
        if ($dryRun) return $result;
        foreach ($paths as $p) {
            $r = $this->safeDelete($p);
            if ($r['ok']) { $result['deleted_count']++; $result['freed_bytes'] += $r['freed']; $result['deleted_paths'][] = $p; }
            else { $result['errors'][] = $p.':'.$r['error']; }
        }
        return $result;
    }

    protected function safeDelete(string $path): array
    {
        if (!str_starts_with($path, $this->base.'/')) return ['ok'=>false,'error'=>'outside_base','freed'=>0];
        if (!is_dir($path)) return ['ok'=>false,'error'=>'not_dir','freed'=>0];
        $name = basename($path);
        $protected = ['saas-platform','customer-site','deployment-system','agents','sandogh','sandogh-releases','sandogh-incoming'];
        foreach ($protected as $p) { if ($name === $p) return ['ok'=>false,'error'=>'protected','freed'=>0]; }
        if (!str_contains($name,'backup')) return ['ok'=>false,'error'=>'not_backup','freed'=>0];
        $size = $this->dirSize($path);
        $this->rrmdir($path);
        if (file_exists($path)) return ['ok'=>false,'error'=>'delete_failed','freed'=>0];
        return ['ok'=>true,'error'=>null,'freed'=>$size];
    }

    protected function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            if ($f->isDir()) @rmdir($f->getRealPath()); else @unlink($f->getRealPath());
        }
        @rmdir($dir);
    }

    protected function dirSize(string $dir): int
    {
        $size = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) { if ($f->isFile()) $size += $f->getSize(); }
        return $size;
    }

    protected function cutoff(string $mode): int
    {
        $days = 1;
        if (preg_match('/^(\d+)d$/', $mode, $m)) $days = (int)$m[1];
        elseif ($mode === 'monthly') $days = 30;
        elseif ($mode === 'all_eligible') $days = 0;
        if ($days === 0) return PHP_INT_MAX;
        return time() - ($days * 86400);
    }

    protected function human(int $b): string
    {
        if ($b < 1024) return $b.' B';
        $u=['KB','MB','GB','TB']; $i=0; $v=$b/1024;
        while ($v>=1024 && $i<count($u)-1){$v/=1024;$i++;}
        return round($v,2).' '.$u[$i];
    }
}