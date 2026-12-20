<?php

namespace App\Filament\Resources\Auctions\Schemas;

use App\Models\Auction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

   
                                                                                
                                                                                
                                                             
  
                                                                               
                            
   
class AuctionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas Lot')
                    ->description(fn (?Auction $record): ?string => $record?->source === Auction::SOURCE_UPSTREAM
                        ? 'Lot ini berasal dari sinkronisasi lelang.go.id. Begitu Anda menyimpan perubahan, lot ini beralih ke pengelolaan manual dan sinkron tidak akan menimpanya lagi — tapi perubahan dari upstream juga berhenti masuk.'
                        : null)
                    ->schema([
                        TextInput::make('title')
                            ->label('Judul Lot')
                            ->required()
                            ->maxLength(2000)
                            ->columnSpanFull()
                            ->helperText('Slug dibuat otomatis dari judul.'),

                        TextInput::make('category')
                            ->label('Kategori')
                            ->datalist(['Tanah', 'Rumah', 'Ruko', 'Pabrik', 'Hotel dan Villa'])
                            ->maxLength(255),

                        Select::make('status')
                            ->label('Status')
                            ->options([
                                Auction::STATUS_ACTIVE => 'Aktif',
                                Auction::STATUS_ENDED => 'Berakhir',
                                Auction::STATUS_ARCHIVED => 'Diarsipkan',
                            ])
                            ->default(Auction::STATUS_ACTIVE)
                            ->required(),

                        TextInput::make('kode_lot')
                            ->label('Kode Lot')
                            ->maxLength(255),

                        TextInput::make('external_id')
                            ->label('ID Lelang (opsional)')
                            ->maxLength(255)
                            ->helperText('Boleh dikosongkan. Kalau diisi dengan id lot dari lelang.go.id, sinkron akan mengenali lot ini — tapi tetap tidak menimpanya selama sumbernya manual.'),
                    ])
                    ->columns(2),

                Section::make('Lokasi')
                    ->schema([
                        TextInput::make('province')
                            ->label('Provinsi')
                            ->default('Bali')
                            ->maxLength(255),
                        TextInput::make('kota')
                            ->label('Kota / Kabupaten')
                            ->maxLength(255),
                        TextInput::make('kecamatan')
                            ->label('Kecamatan')
                            ->maxLength(255),
                        Textarea::make('alamat')
                            ->label('Alamat')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])
                    ->columns(3),

                Section::make('Jadwal & Harga')
                    ->schema([
                        TextInput::make('harga_limit')
                            ->label('Harga Limit')
                            ->numeric()
                            ->prefix('Rp')
                            ->required()
                            ->helperText('Harga yang ditayangkan ke publik.'),

                        TextInput::make('nilai_jaminan')
                            ->label('Nilai Jaminan')
                            ->numeric()
                            ->prefix('Rp')
                            ->helperText('Internal — tidak pernah ikut dipublikasikan.'),

                                                                                      
                                                                                      
                                                                                        
                                                                                     
                                                                                       
                        DateTimePicker::make('tanggal_lelang')
                            ->label('Tanggal Lelang')
                            ->helperText('Lot tanpa tanggal tidak muncul di daftar "Akan Datang".'),

                        DateTimePicker::make('batas_akhir_penawaran')
                            ->label('Batas Akhir Penawaran'),

                        TextInput::make('kpknl_name')
                            ->label('KPKNL')
                            ->maxLength(255),
                    ])
                    ->columns(2),

                Section::make('Detail Objek')
                    ->schema([
                        TextInput::make('jenis_barang')
                            ->label('Jenis Barang')
                            ->maxLength(255),
                        TextInput::make('jenis_objek')
                            ->label('Jenis Objek')
                            ->maxLength(255),
                        TextInput::make('luas')
                            ->label('Luas')
                            ->numeric()
                            ->suffix('m²')
                            ->helperText('Dipakai untuk menghitung harga per are (1 are = 100 m²).'),
                        TextInput::make('bukti_kepemilikan')
                            ->label('Bukti Kepemilikan')
                            ->maxLength(255),
                        TextInput::make('bukti_kepemilikan_no')
                            ->label('No. Bukti Kepemilikan')
                            ->maxLength(255),
                        DatePicker::make('bukti_kepemilikan_tgl')
                            ->label('Tgl Bukti Kepemilikan'),
                        Textarea::make('description')
                            ->label('Deskripsi')
                            ->rows(5)
                            ->columnSpanFull()
                            ->helperText('Ikut dipublikasikan. Nomor telepon dan tautan otomatis dibuang saat diposting.'),
                    ])
                    ->columns(3),

                Section::make('Detail Tambahan')
                    ->description('Hasil riset internal — tidak ikut dipublikasikan. Lot yang belum lengkap muncul di Tugas Lengkapi Lot.')
                    ->schema(AuctionResearchFields::all())
                    ->columns(3),

                Section::make('Penjual (internal)')
                    ->description('Tidak pernah ikut dipublikasikan ke sosial media.')
                    ->schema([
                        TextInput::make('seller_name')
                            ->label('Nama Penjual')
                            ->maxLength(255),
                        TextInput::make('seller_phone')
                            ->label('Telepon Penjual')
                            ->maxLength(255),
                        Textarea::make('seller_address')
                            ->label('Alamat Penjual')
                            ->rows(2),
                    ])
                    ->columns(2)
                    ->collapsed(),

                Section::make('Media')
                    ->schema([
                        FileUpload::make('photos')
                            ->label('Foto Lot')
                            ->image()
                            ->multiple()
                            ->reorderable()
                            ->disk(media_disk_name())
                            ->visibility('public')
                            ->directory('auction/photos')
                                                                                       
                                                                                     
                                                                                        
                                                                                        
                                                                                        
                                                                                  
                                                                                      
                                                                                   
                            ->fetchFileInformation(false)
                                                                                    
                                                           
                            ->getUploadedFileUsing(function (FileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                                if (! str_contains($file, '://') && ! str_starts_with($file, '/')) {
                                    return $component->getUploadedFile($file, $storedFileNames);
                                }

                                return [
                                    'name' => basename((string) (parse_url($file, PHP_URL_PATH) ?: $file)),
                                    'size' => 0,
                                    'type' => null,
                                    'url' => $file,
                                ];
                            })
                            ->columnSpanFull()
                            ->helperText('Foto pertama dipakai sebagai cover. Reel Buffer dibuat dari foto-foto ini, jadi lot tanpa foto tidak akan diposting.'),
                    ]),

                Section::make('Posting Sosial Media')
                    ->description('Lot wajib disetujui admin melalui Verifikasi Posting Lelang. Sakelar ini tidak menggantikan persetujuan. Lot tetap tampil di website.')
                    ->schema([
                        Toggle::make('social_posting_enabled')
                            ->label('Izinkan posting ke sosial media')
                            ->default(true)
                            ->live()
                            ->helperText('Matikan agar lot tidak dipilih untuk posting baru di Buffer maupun Facebook Marketplace.'),
                        Textarea::make('social_posting_disabled_reason')
                            ->label('Alasan tidak diposting')
                            ->rows(3)
                            ->maxLength(2000)
                            ->visible(fn (Get $get): bool => ! (bool) $get('social_posting_enabled'))
                            ->columnSpanFull(),
                    ]),

                Section::make('Catatan')
                    ->schema([
                        Textarea::make('admin_notes')
                            ->label('Catatan Admin')
                            ->rows(4)
                            ->columnSpanFull()
                            ->helperText('Internal — tidak pernah ikut dipublikasikan.'),
                    ]),
            ]);
    }
}
