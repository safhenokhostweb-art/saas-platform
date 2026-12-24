<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Services\DevOps\BackupManagementService;
use Illuminate\Support\Facades\File;

class BackupManagementTest extends TestCase
{
    public function test_safe_path_rejects_outside(): void
    {
        $svc = new BackupManagementService();
        $this->assertNull($svc->safePath('C:\\Windows\\System32'));
    }

    public function test_delete_one_rejects_traversal(): void
    {
        $svc = new BackupManagementService();
        $r = $svc->deleteOne('C:\\Windows\\win.ini');
        $this->assertFalse($r['ok']);
        $this->assertEquals('path_not_allowed', $r['error']);
    }
}