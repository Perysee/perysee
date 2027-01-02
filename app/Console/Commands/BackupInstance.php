<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Backups\BackupArchive;
use App\Backups\BackupException;
use App\Updates\UpdateException;
use Illuminate\Console\Command;

class BackupInstance extends Command
{
    protected $signature = 'perysee:backup
        {--output= : Where to write the archive (default: storage/app/private/updates/archives/)}
        {--dump=auto : Database dump method: auto, native (mariadb-dump) or php}';

    protected $description = 'Back up the database, the private files, the modules and the application key into one archive';

    public function handle(BackupArchive $archive): int
    {
        $dump = (string) $this->option('dump');
        if (! in_array($dump, ['auto', 'native', 'php'], true)) {
            $this->error('Use --dump=auto, native or php.');

            return self::FAILURE;
        }
        try {
            $path = $archive->create($this->option('output') ?: null, $dump);
        } catch (BackupException|UpdateException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->line("Backup written to {$path}");
        $this->warn('It holds the application key, the database password and all the data: copy it off this server and keep it private.');

        return self::SUCCESS;
    }
}
