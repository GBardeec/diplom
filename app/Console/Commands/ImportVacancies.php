<?php

namespace App\Console\Commands;

use App\Services\Parse\Interfaces\ParserInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:test')]
#[Description('Полная атомарная выгрузка вакансий и навыков из API Хабр Карьеры без очистки базы')]
class ImportVacancies extends Command
{
    public function handle(ParserInterface $parser): void
    {
        $this->info('Сначала загружаю все данные, затем сохраню их одной транзакцией…');
        $parser->handle();
        $this->info('Импорт завершён. Новые данные добавлены, существующие обновлены, прежние не удалялись.');
        $this->info('Карта рыночных уровней и переходов между ролями пересчитана по актуальным данным.');
    }
}
