<?php

namespace App\Http\Controllers;

use App\Models\Backup;
use App\Services\BackupService;
use Illuminate\Http\Request;

class BackupController extends Controller
{
    public function index(BackupService $service)
    {
        return view('backups.index', ['backups' => Backup::with('user')->orderByDesc('id')->paginate(30), 'dir' => $service->directory()]);
    }

    public function store(Request $request, BackupService $service)
    {
        $b = $service->create('manual', $request->user()->id);

        return back()->with('success', "Backup berhasil dibuat: {$b->filename}");
    }

    /** Backup dibuat dan langsung diunduh, tanpa disimpan di server. */
    public function downloadNow(Request $request, BackupService $service)
    {
        $name = 'smartmart-'.now()->format('Ymd-His').'-unduhan.sql.gz';
        \App\Services\AuditLogger::log('backup', 'system', "Backup diunduh langsung: {$name}");

        return response()->streamDownload(fn () => $service->stream(), $name, [
            'Content-Type' => 'application/gzip',
            'X-Accel-Buffering' => 'no',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function download(Backup $backup)
    {
        abort_unless($backup->status === 'success' && is_file($backup->path), 404, 'File backup tidak ditemukan.');

        return response()->download($backup->path, $backup->filename);
    }

    public function restore(Request $request, Backup $backup, BackupService $service)
    {
        $request->validate(['confirm' => 'required|in:RESTORE'], ['confirm.in' => 'Ketik RESTORE untuk konfirmasi.']);
        $service->restore($backup->path, $request->user()->id);

        return redirect()->route('backups.index')->with('success', "Database dipulihkan dari {$backup->filename}. Backup pengaman sebelum restore juga telah dibuat.");
    }

    public function uploadRestore(Request $request, BackupService $service)
    {
        $request->validate(['file' => 'required|file|max:512000', 'confirm' => 'required|in:RESTORE'], ['confirm.in' => 'Ketik RESTORE untuk konfirmasi.']);
        $name = $request->file('file')->getClientOriginalName();
        abort_unless(str_ends_with($name, '.sql.gz'), 422, 'File harus berformat .sql.gz hasil backup aplikasi ini.');
        $dest = $service->directory().DIRECTORY_SEPARATOR.'uploaded-'.now()->format('Ymd-His').'.sql.gz';
        $request->file('file')->move(dirname($dest), basename($dest));
        $service->restore($dest, $request->user()->id);

        return redirect()->route('backups.index')->with('success', 'Database dipulihkan dari file unggahan.');
    }

    public function destroy(Backup $backup)
    {
        @unlink($backup->path);
        $backup->delete();

        return back()->with('success', 'Backup dihapus.');
    }
}
