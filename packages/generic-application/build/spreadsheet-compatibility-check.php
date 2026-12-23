<?php

/** Benign, synthetic compatibility checks; no HTTP, process, database or app boot. */
require dirname(__DIR__).'/vendor/autoload.php';

use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;

final class SpreadsheetCompatibilityProbe extends Exporter
{
    public static function getColumns(): array { return []; }
    public static function getCompletedNotificationBody(Export $export): string { return ''; }
    public function getXlsxHeaderCellStyle(): ?Style { return new Style(fontBold:true,fontColor:'123456'); }
}

$passed = 0;
$check = static function (bool $condition, string $message) use (&$passed): void {
    if (!$condition) throw new RuntimeException($message);
    $passed++;
};
$version = Composer\InstalledVersions::getPrettyVersion('openspout/openspout');
$check($version === 'v5.16.2', 'The real audited patched OpenSpout version must be installed.');
$check(Composer\InstalledVersions::getPrettyVersion('filament/actions') === 'v4.17.5', 'Rebase/review the compatibility copy before upgrading Filament actions.');
$check(realpath((new ReflectionClass(Exporter::class))->getFileName()) === realpath(dirname(__DIR__).'/compat/filament4/Exporter.php'), 'The reviewed compatibility exporter must win autoload resolution.');
$upstream = file_get_contents(dirname(__DIR__).'/vendor/filament/actions/src/Exports/Exporter.php');
$original = '        return Row::fromValues($values, $style);';
$replacement = "        if (\$style === null) {\n            return Row::fromValues(\$values);\n        }\n\n        return Row::fromValuesWithStyles(\$values, array_fill_keys(array_keys(\$values), \$style));";
$header = "/**\n * Filament v4.17.5 Exporter, MIT licensed; see LICENSE.txt in this directory.\n * Only makeXlsxRow is adapted to the OpenSpout 5 immutable-row API.\n * Rebase this compatibility copy whenever filament/actions is upgraded.\n */\n";
$check(substr_count($upstream,$original)===1, 'The reviewed upstream row implementation must match exactly.');
$expected = str_replace("<?php\n","<?php\n\n".$header,str_replace($original,$replacement,$upstream));
$check(file_get_contents(dirname(__DIR__).'/compat/filament4/Exporter.php')===$expected,'No unreviewed upstream exporter changes are allowed.');
$exporter = (new ReflectionClass(SpreadsheetCompatibilityProbe::class))->newInstanceWithoutConstructor();
$values = ['Ubud', 123, 4.5, true, null, 'Selesai'];
$check($exporter->makeXlsxRow($values)->toArray() === $values, 'Default export rows must keep typed values.');
$check($exporter->makeXlsxHeaderRow(['Nama','Luas'])->toArray() === ['Nama','Luas'], 'Header rows must keep their order.');
$style = new Style(fontBold: true, fontSize: 14, fontColor: '123456');
$styled = $exporter->makeXlsxRow($values, $style);
$check($styled->toArray() === $values, 'Styled exports must keep typed values.');
$check(count($styled->cells) === count($values), 'All values must be exported.');
foreach ($styled->cells as $cell) {
    $check($cell->style === $style, 'Apply the supplied immutable style to each cell.');
}
$check($style->fontBold && $style->fontSize === 14 && $style->fontColor === '123456', 'Style input must remain immutable.');
$check($exporter->makeXlsxRow([], $style)->toArray() === [], 'Empty styled row must remain valid.');
$check($exporter->makeXlsxHeaderRow(['Nama'], $style)->cells[0]->style === $style, 'Styled headers must use the same compatibility path.');
$check($exporter->getXlsxWriterOptions() === null, 'Default Filament writer options remain compatible.');

$scratch = sys_get_temp_dir().'/property-spreadsheet-compat-'.bin2hex(random_bytes(8));
if (!mkdir($scratch,0700)) throw new RuntimeException('Cannot create isolated fixture directory.');
$files = [];
$directories = [];
try {
    $xlsx = $scratch.'/synthetic.xlsx'; $files[] = $xlsx;
    $writer = new OpenSpout\Writer\XLSX\Writer($exporter->getXlsxWriterOptions());
    $writer->openToFile($xlsx);
    $writer->getCurrentSheet()->setName('Rumah');
    $writer->addRow($exporter->makeXlsxHeaderRow(['Nama','Harga'], $style));
    $writer->addRow($exporter->makeXlsxRow(['Rumah contoh',123.5]));
    $writer->addNewSheetAndMakeItCurrent()->setName('Tanah');
    $writer->addRow(Row::fromValues(['Tanah contoh',250]));
    $writer->close();
    $reader = new OpenSpout\Reader\XLSX\Reader(); $reader->open($xlsx);
    $sheets = [];
    foreach($reader->getSheetIterator() as $sheet) {
        $rows=[];
        foreach($sheet->getRowIterator() as $row) $rows[]=$row->toArray();
        $sheets[$sheet->getName()]=$rows;
    }
    $reader->close();
    $check(array_keys($sheets) === ['Rumah','Tanah'], 'Multi-sheet export names must survive roundtrip.');
    $check($sheets['Rumah'][0] === ['Nama','Harga'] && $sheets['Rumah'][1] === ['Rumah contoh',123.5], 'XLSX export/read preserves headers and numbers.');
    $check($sheets['Tanah'][0] === ['Tanah contoh',250], 'Second-sheet row survives roundtrip.');
    $zip = new ZipArchive(); $check($zip->open($xlsx) === true, 'Generated workbook is a readable ZIP.');
    $styles = $zip->getFromName('xl/styles.xml'); $zip->close();
    $check(is_string($styles) && str_contains($styles,'123456') && str_contains($styles,'<b'), 'Header formatting must be written to XLSX.');

    foreach(['CSV','ODS'] as $format) {
        $path=$scratch.'/synthetic.'.strtolower($format);$files[]=$path;
        $writerClass='OpenSpout\\Writer\\'.$format.'\\Writer';
        $readerClass='OpenSpout\\Reader\\'.$format.'\\Reader';
        $writer=new $writerClass();$writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Nama','Keterangan']));
        $writer->addRow(Row::fromValues(['Contoh Bali','Teks é dan spasi']));$writer->close();
        $reader=new $readerClass();$reader->open($path);$rows=[];
        foreach($reader->getSheetIterator() as $sheet) foreach($sheet->getRowIterator() as $row) $rows[]=$row->toArray();
        $reader->close();
        $check($rows === [['Nama','Keterangan'],['Contoh Bali','Teks é dan spasi']], $format.' normal-file roundtrip must preserve text.');
    }

    // Exercise the real locked Filament queue job using only a synthetic local disk.
    $container = new Illuminate\Container\Container();
    Illuminate\Container\Container::setInstance($container);
    Illuminate\Support\Facades\Facade::setFacadeApplication($container);
    $container->instance('config',new Illuminate\Config\Repository(['filesystems'=>['default'=>'synthetic','disks'=>['synthetic'=>['driver'=>'local','root'=>$scratch,'throw'=>true]]]]));
    $container->singleton('filesystem',fn($app)=>new Illuminate\Filesystem\FilesystemManager($app));
    $export = (new Export())->forceFill(['id'=>77,'file_disk'=>'synthetic','file_name'=>'job-workbook','exporter'=>SpreadsheetCompatibilityProbe::class]);
    $disk = Illuminate\Support\Facades\Storage::disk('synthetic');
    $directory = $export->getFileDirectory();
    $directories = [$scratch.'/'.$directory,$scratch.'/filament_exports'];
    foreach(['headers.csv'=>"Nama,Catatan\n",'000001.csv'=>"Contoh Bali,\"Teks é dan koma, benar\"\n",'000002.csv'=>"Contoh Kedua,Selesai\n"] as $name=>$contents) {
        $files[]=$scratch.'/'.$directory.'/'.$name;$disk->put($directory.'/'.$name,$contents);
    }
    $files[]=$scratch.'/'.$directory.'/job-workbook.xlsx';
    (new Filament\Actions\Exports\Jobs\CreateXlsxFile($export,[],[]))->handle();
    $check($disk->exists($directory.'/job-workbook.xlsx'),'The real Filament XLSX job writes its workbook.');
    $reader=new OpenSpout\Reader\XLSX\Reader();$reader->open($scratch.'/'.$directory.'/job-workbook.xlsx');$rows=[];
    foreach($reader->getSheetIterator() as $sheet) foreach($sheet->getRowIterator() as $row) $rows[]=$row->toArray();
    $reader->close();
    $check($rows===[['Nama','Catatan'],['Contoh Bali','Teks é dan koma, benar'],['Contoh Kedua','Selesai']],'Queue XLSX export preserves header, CSV quoting and every chunk.');
    $path=$scratch.'/on-demand.xlsx';$files[]=$path;
    $writer=new OpenSpout\Writer\XLSX\Writer();$writer->openToFile($path);
    (new Filament\Actions\Exports\ContentGenerators\XlsxExportContentGenerator())($export,$writer);$writer->close();
    $reader=new OpenSpout\Reader\XLSX\Reader();$reader->open($path);$onDemand=[];
    foreach($reader->getSheetIterator() as $sheet) foreach($sheet->getRowIterator() as $row) $onDemand[]=$row->toArray();
    $reader->close();$check($onDemand===$rows,'On-demand Filament content generator preserves the same rows.');
} finally {
    foreach($files as $file) if(is_file($file)) unlink($file);
    foreach($directories as $directory) if(is_dir($directory)) rmdir($directory);
    rmdir($scratch);
}

echo json_encode(['spreadsheet_compatibility_checks'=>$passed,'filament'=>'4.17.5','openspout'=>$version,
    'formats'=>['CSV','XLSX','ODS'],'fixtures'=>'synthetic only','external_requests'=>0,'database_access'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
