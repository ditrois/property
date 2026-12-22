<?php

namespace Database\Seeders;

use App\Models\Location;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $json = '{
            "name": "Bali",
            "children": [
                {
                "name": "Kabupaten Jembrana",
                "children": [
                    {
                    "name": "Negara",
                    "children": [
                        { "name": "Baler Bale Agung" },
                        { "name": "Banjar Tengah" },
                        { "name": "Lelateng" },
                        { "name": "Loloan Barat" },
                        { "name": "Cupel" },
                        { "name": "Baluk" },
                        { "name": "Banyubiru" },
                        { "name": "Kaliakah" },
                        { "name": "Berangbang" },
                        { "name": "Tegal Badeng Timur" },
                        { "name": "Tegal Badeng Barat" },
                        { "name": "Pengambengan" }
                    ]
                    },
                    {
                    "name": "Mendoyo",
                    "children": [
                        { "name": "Tegalcangkring" },
                        { "name": "Mendoyo Dauh Tukad" },
                        { "name": "Pohsanten" },
                        { "name": "Mendoyo Dangin Tukad" },
                        { "name": "Pergung" },
                        { "name": "Delodberawah" },
                        { "name": "Penyaringan" },
                        { "name": "Yehembang" },
                        { "name": "Yeh Sumbul" },
                        { "name": "Yehembang Kauh" },
                        { "name": "Yehembang Kangin" }
                    ]
                    },
                    {
                    "name": "Pekutatan",
                    "children": [
                        { "name": "Medewi" },
                        { "name": "Pulukan" },
                        { "name": "Asahduren" },
                        { "name": "Pekutatan" },
                        { "name": "Pangyangan" },
                        { "name": "Gumbrih" },
                        { "name": "Manggissari" },
                        { "name": "Pengeragoan" }
                    ]
                    },
                    {
                    "name": "Melaya",
                    "children": [
                        { "name": "Gilimanuk" },
                        { "name": "Melaya" },
                        { "name": "Belimbingsari" },
                        { "name": "Ekasari" },
                        { "name": "Nusasari" },
                        { "name": "Warnasari" },
                        { "name": "Candikusuma" },
                        { "name": "Tuwed" },
                        { "name": "Tukadaya" },
                        { "name": "Manistutu" }
                    ]
                    },
                    {
                    "name": "Jembrana",
                    "children": [
                        { "name": "Pendem" },
                        { "name": "Loloan Timur" },
                        { "name": "Dauhwaru" },
                        { "name": "Sangkaragung" },
                        { "name": "Perancak" },
                        { "name": "Batu Agung" },
                        { "name": "Budeng" },
                        { "name": "Air Kuning" },
                        { "name": "Yehkuning" },
                        { "name": "Dangintukadaya" }
                    ]
                    }
                ]
                },
                {
                "name": "Kabupaten Tabanan",
                "children": [
                    {
                    "name": "Selemadeg",
                    "children": [
                        { "name": "Bajera" },
                        { "name": "Wanagiri" },
                        { "name": "Pupuan Sawah" },
                        { "name": "Berembeng" },
                        { "name": "Selemadeg" },
                        { "name": "Serampingan" },
                        { "name": "Antap" },
                        { "name": "Wanagiri Kauh" },
                        { "name": "Manikyang" },
                        { "name": "Bajera Utara" }
                    ]
                    },
                    {
                    "name": "Selemadeg Timur",
                    "children": [
                        { "name": "Gunung Salak" },
                        { "name": "Gadungan" },
                        { "name": "Bantas" },
                        { "name": "Mambang" },
                        { "name": "Megati" },
                        { "name": "Tangguntiti" },
                        { "name": "Beraban" },
                        { "name": "Tegal Mengkeb" },
                        { "name": "Dalang" },
                        { "name": "Gadungsari" }
                    ]
                    },
                    {
                    "name": "Selemadeg Barat",
                    "children": [
                        { "name": "Mundeh" },
                        { "name": "Mundeh Kangin" },
                        { "name": "Lalanglinggah" },
                        { "name": "Antosari" },
                        { "name": "Lumbung" },
                        { "name": "Lumbung Kauh" },
                        { "name": "Tiying Gading" },
                        { "name": "Mundeh Kauh" },
                        { "name": "Angkah" },
                        { "name": "Selabih" },
                        { "name": "Bengkel Sari" }
                    ]
                    },
                    {
                    "name": "Kerambitan",
                    "children": [
                        { "name": "Tibubiu" },
                        { "name": "Kelating" },
                        { "name": "Penarukan" },
                        { "name": "Belumbang" },
                        { "name": "Tista" },
                        { "name": "Kerambitan" },
                        { "name": "Pangkung Karung" },
                        { "name": "Samsam" },
                        { "name": "Kukuh" },
                        { "name": "Baturiti" },
                        { "name": "Meliling" },
                        { "name": "Sembung Gede" },
                        { "name": "Batuaji" },
                        { "name": "Kesiut" },
                        { "name": "Timpag" }
                    ]
                    },
                    {
                    "name": "Tabanan",
                    "children": [
                        { "name": "Sudimara" },
                        { "name": "Gubug" },
                        { "name": "Bongan" },
                        { "name": "Delod Peken" },
                        { "name": "Dauh Peken" },
                        { "name": "Dajan Peken" },
                        { "name": "Denbantas" },
                        { "name": "Subamia" },
                        { "name": "Wanasari" },
                        { "name": "Tunjuk" },
                        { "name": "Buahan" },
                        { "name": "Sesandan" }
                    ]
                    },
                    {
                    "name": "Kediri",
                    "children": [
                        { "name": "Bengkel" },
                        { "name": "Pangkung Tibah" },
                        { "name": "Belalang" },
                        { "name": "Beraban" },
                        { "name": "Buwit" },
                        { "name": "Cepaka" },
                        { "name": "Kaba-kaba" },
                        { "name": "Nyambu" },
                        { "name": "Pandak Bandung" },
                        { "name": "Pandak Gede" },
                        { "name": "Nyitdah" },
                        { "name": "Pejaten" },
                        { "name": "Kediri" },
                        { "name": "Abian Tuwung" },
                        { "name": "Banjar Anyar" }
                    ]
                    },
                    {
                    "name": "Marga",
                    "children": [
                        { "name": "Kukuh" },
                        { "name": "Beringkit Belayu" },
                        { "name": "Peken Belayu" },
                        { "name": "Batannyuh" },
                        { "name": "Tegaljadi" },
                        { "name": "Kuwum" },
                        { "name": "Selanbawak" },
                        { "name": "Marga" },
                        { "name": "Petiga" },
                        { "name": "Cau Belayu" },
                        { "name": "Tua" },
                        { "name": "Payangan" },
                        { "name": "Marga Dajan Puri" },
                        { "name": "Marga Dauh Puri" },
                        { "name": "Geluntung" },
                        { "name": "Baru" }
                    ]
                    },
                    {
                    "name": "Penebel",
                    "children": [
                        { "name": "Rejasa" },
                        { "name": "Jegu" },
                        { "name": "Riang Gede" },
                        { "name": "Buruan" },
                        { "name": "Biaung" },
                        { "name": "Pitra" },
                        { "name": "Penatahan" },
                        { "name": "Tengkudak" },
                        { "name": "Mengesta" },
                        { "name": "Penebel" },
                        { "name": "Babahan" },
                        { "name": "Senganan" },
                        { "name": "Jatiluwih" },
                        { "name": "Wongaya Gede" },
                        { "name": "Tajen" },
                        { "name": "Tegallinggah" },
                        { "name": "Pesagi" },
                        { "name": "Sangketan" }
                    ]
                    },
                    {
                    "name": "Baturiti",
                    "children": [
                        { "name": "Perean" },
                        { "name": "Luwus" },
                        { "name": "Apuan" },
                        { "name": "Angseri" },
                        { "name": "Bangli" },
                        { "name": "Baturiti" },
                        { "name": "Antapan" },
                        { "name": "Candikuning" },
                        { "name": "Mekarsari" },
                        { "name": "Batunya" },
                        { "name": "Perean Tengah" },
                        { "name": "Perean Kangin" }
                    ]
                    },
                    {
                    "name": "Pupuan",
                    "children": [
                        { "name": "Belimbing" },
                        { "name": "Sanda" },
                        { "name": "Batungsel" },
                        { "name": "Kebon Padangan" },
                        { "name": "Munduktemu" },
                        { "name": "Pujungan" },
                        { "name": "Pupuan" },
                        { "name": "Bantiran" },
                        { "name": "Padangan" },
                        { "name": "Jelijih Punggang" },
                        { "name": "Belatungan" },
                        { "name": "Pajahan" },
                        { "name": "Karyasari" },
                        { "name": "Sai" }
                    ]
                    }
                ]
                },
                {
                "name": "Kabupaten Badung",
                "children": [
                    {
                    "name": "Kuta",
                    "children": [
                        { "name": "Tuban" },
                        { "name": "Kuta" },
                        { "name": "Kedonganan" },
                        { "name": "Legian" },
                        { "name": "Seminyak" }
                    ]
                    },
                    {
                    "name": "Mengwi",
                    "children": [
                        { "name": "Kapal" },
                        { "name": "Sempidi" },
                        { "name": "Abianbase" },
                        { "name": "Sading" },
                        { "name": "Lukluk" },
                        { "name": "Munggu" },
                        { "name": "Buduk" },
                        { "name": "Mengwitani" },
                        { "name": "Penarungan" },
                        { "name": "Sembung" },
                        { "name": "Baha" },
                        { "name": "Mengwi" },
                        { "name": "Kekeran" },
                        { "name": "Sobangan" },
                        { "name": "Gulingan" },
                        { "name": "Werdi Bhuwana" },
                        { "name": "Cemagi" },
                        { "name": "Pererenan" },
                        { "name": "Tumbakbayuh" },
                        { "name": "Kuwum" }
                    ]
                    },
                    {
                    "name": "Abiansemal",
                    "children": [
                        { "name": "Darmasaba" },
                        { "name": "Sibangkaja" },
                        { "name": "Sibanggede" },
                        { "name": "Jagapati" },
                        { "name": "Angantaka" },
                        { "name": "Sedang" },
                        { "name": "Mambal" },
                        { "name": "Abiansemal" },
                        { "name": "Bongkasa" },
                        { "name": "Taman" },
                        { "name": "Blahkiuh" },
                        { "name": "Ayunan" },
                        { "name": "Sangeh" },
                        { "name": "Punggul" },
                        { "name": "Mekar Bhuwana" },
                        { "name": "Abiansemal Dauh Yeh Cani" },
                        { "name": "Selat" },
                        { "name": "Bongkasa Pertiwi" }
                    ]
                    },
                    {
                    "name": "Petang",
                    "children": [
                        { "name": "Carangsari" },
                        { "name": "Petang" },
                        { "name": "Belok/Sidan" },
                        { "name": "Pelaga" },
                        { "name": "Getasan" },
                        { "name": "Pangsan" },
                        { "name": "Sulangai" }
                    ]
                    },
                    {
                    "name": "Kuta Selatan",
                    "children": [
                        { "name": "Benoa" },
                        { "name": "Tanjung Benoa" },
                        { "name": "Jimbaran" },
                        { "name": "Pecatu" },
                        { "name": "Ungasan" },
                        { "name": "Kutuh" }
                    ]
                    },
                    {
                    "name": "Kuta Utara",
                    "children": [
                        { "name": "Kerobokan Kelod" },
                        { "name": "Kerobokan" },
                        { "name": "Kerobokan Kaja" },
                        { "name": "Tibubeneng" },
                        { "name": "Canggu" },
                        { "name": "Dalung" }
                    ]
                    }
                ]
                },
                {
                "name": "Kabupaten Gianyar",
                "children": [
                    {
                    "name": "Sukawati",
                    "children": [
                        { "name": "Batubulan" },
                        { "name": "Ketewel" },
                        { "name": "Guwang" },
                        { "name": "Sukawati" },
                        { "name": "Celuk" },
                        { "name": "Singapadu" },
                        { "name": "Batuan" },
                        { "name": "Kemenuh" },
                        { "name": "Batubulan Kangin" },
                        { "name": "Singapadu Tengah" },
                        { "name": "Singapadu Kaler" },
                        { "name": "Batuan Kaler" }
                    ]
                    },
                    {
                    "name": "Blahbatuh",
                    "children": [
                        { "name": "Saba" },
                        { "name": "Pering" },
                        { "name": "Keramas" },
                        { "name": "Belega" },
                        { "name": "Blahbatuh" },
                        { "name": "Buruan" },
                        { "name": "Bedulu" },
                        { "name": "Medahan" },
                        { "name": "Bona" }
                    ]
                    },
                    {
                    "name": "Gianyar",
                    "children": [
                        { "name": "Samplangan" },
                        { "name": "Abianbase" },
                        { "name": "Gianyar" },
                        { "name": "Bitera" },
                        { "name": "Beng" },
                        { "name": "Tulikup" },
                        { "name": "Sidan" },
                        { "name": "Lebih" },
                        { "name": "Bakbakan" },
                        { "name": "Siangan" },
                        { "name": "Suwat" },
                        { "name": "Petak" },
                        { "name": "Serongga" },
                        { "name": "Petak Kaja" },
                        { "name": "Temesi" },
                        { "name": "Sumita" },
                        { "name": "Tegal Tugu" }
                    ]
                    },
                    {
                    "name": "Tampaksiring",
                    "children": [
                        { "name": "Pejeng" },
                        { "name": "Sanding" },
                        { "name": "Tampaksiring" },
                        { "name": "Manukaya" },
                        { "name": "Pejeng Kawan" },
                        { "name": "Pejeng Kaja" },
                        { "name": "Pejeng Kangin" },
                        { "name": "Pejeng Kelod" }
                    ]
                    },
                    {
                    "name": "Ubud",
                    "children": [
                        { "name": "Ubud" },
                        { "name": "Lodtunduh" },
                        { "name": "Mas" },
                        { "name": "Singakerta" },
                        { "name": "Kedewatan" },
                        { "name": "Peliatan" },
                        { "name": "Petulu" },
                        { "name": "Sayan" }
                    ]
                    },
                    {
                    "name": "Tegallalang",
                    "children": [
                        { "name": "Keliki" },
                        { "name": "Tegallalang" },
                        { "name": "Kenderan" },
                        { "name": "Kedisan" },
                        { "name": "Pupuan" },
                        { "name": "Sebatu" },
                        { "name": "Taro" }
                    ]
                    },
                    {
                    "name": "Payangan",
                    "children": [
                        { "name": "Melinggih" },
                        { "name": "Kelusa" },
                        { "name": "Bukian" },
                        { "name": "Puhu" },
                        { "name": "Buahan" },
                        { "name": "Kerta" },
                        { "name": "Melinggih Kelod" },
                        { "name": "Buahan Kaja" },
                        { "name": "Bresela" }
                    ]
                    }
                ]
                },
                {
                "name": "Kabupaten Klungkung",
                "children": [
                    {
                    "name": "Nusa Penida",
                    "children": [
                        { "name": "Sakti" },
                        { "name": "Batumadeg" },
                        { "name": "Klumpu" },
                        { "name": "Batukandik" },
                        { "name": "Sekartaji" },
                        { "name": "Tanglad" },
                        { "name": "Suana" },
                        { "name": "Batununggul" },
                        { "name": "Kutampi" },
                        { "name": "Ped" },
                        { "name": "Kampung Toyapakeh" },
                        { "name": "Lembongan" },
                        { "name": "Jungutbatu" },
                        { "name": "Pejukutan" },
                        { "name": "Kutampi Kaler" },
                        { "name": "Bunga Mekar" }
                    ]
                    },
                    {
                    "name": "Banjarangkan",
                    "children": [
                        { "name": "Negari" },
                        { "name": "Takmung" },
                        { "name": "Banjarangkan" },
                        { "name": "Tusan" },
                        { "name": "Bakas" },
                        { "name": "Getakan" },
                        { "name": "Tihingan" },
                        { "name": "Aan" },
                        { "name": "Nyalian" },
                        { "name": "Bungbungan" },
                        { "name": "Timuhun" },
                        { "name": "Nyanglan" },
                        { "name": "Tohpati" }
                    ]
                    },
                    {
                    "name": "Klungkung",
                    "children": [
                        { "name": "Semarapura Kaja" },
                        { "name": "Semarapura Kauh" },
                        { "name": "Semarapura Tengah" },
                        { "name": "Semarapura Kangin" },
                        { "name": "Semarapura Klod Kangin" },
                        { "name": "Semarapura Klod" },
                        { "name": "Satra" },
                        { "name": "Tojan" },
                        { "name": "Gelgel" },
                        { "name": "Kampung Gelgel" },
                        { "name": "Jumpai" },
                        { "name": "Tangkas" },
                        { "name": "Kamasan" },
                        { "name": "Akah" },
                        { "name": "Manduang" },
                        { "name": "Selat" },
                        { "name": "Tegak" },
                        { "name": "Selisihan" }
                    ]
                    },
                    {
                    "name": "Dawan",
                    "children": [
                        { "name": "Paksebali" },
                        { "name": "Sampalan Tengah" },
                        { "name": "Sampalan Klod" },
                        { "name": "Sulang" },
                        { "name": "Gunaksa" },
                        { "name": "Kusamba" },
                        { "name": "Kampung Kusamba" },
                        { "name": "Pesinggahan" },
                        { "name": "Dawan Klod" },
                        { "name": "Pikat" },
                        { "name": "Dawan Kaler" },
                        { "name": "Besan" }
                    ]
                    }
                ]
                },
                {
                "name": "Kabupaten Bangli",
                "children": [
                    {
                    "name": "Susut",
                    "children": [
                        { "name": "Apuan" },
                        { "name": "Demulih" },
                        { "name": "Abuan" },
                        { "name": "Susut" },
                        { "name": "Sulahan" },
                        { "name": "Penglumbaran" },
                        { "name": "Tiga" },
                        { "name": "Selat" },
                        { "name": "Pengiangan" }
                    ]
                    },
                    {
                    "name": "Bangli",
                    "children": [
                        { "name": "Bebalang" },
                        { "name": "Kawan" },
                        { "name": "Cempaga" },
                        { "name": "Kubu" },
                        { "name": "Bunutin" },
                        { "name": "Tamanbali" },
                        { "name": "Kayubihi" },
                        { "name": "Pengotan" },
                        { "name": "Landih" }
                    ]
                    },
                    {
                    "name": "Tembuku",
                    "children": [
                        { "name": "Jehem" },
                        { "name": "Tembuku" },
                        { "name": "Yangapi" },
                        { "name": "Undisan" },
                        { "name": "Bangbang" },
                        { "name": "Peninjoan" }
                    ]
                    },
                    {
                    "name": "Kintamani",
                    "children": [
                        { "name": "Mengani" },
                        { "name": "Binyan" },
                        { "name": "Ulian" },
                        { "name": "Bunutin" },
                        { "name": "Langgahan" },
                        { "name": "Lembean" },
                        { "name": "Manikliyu" },
                        { "name": "Bayung Cerik" },
                        { "name": "Mangguh" },
                        { "name": "Belancan" },
                        { "name": "Katung" },
                        { "name": "Banua" },
                        { "name": "Abuan" },
                        { "name": "Bonyoh" },
                        { "name": "Sekaan" },
                        { "name": "Bayung Gede" },
                        { "name": "Sekardadi" },
                        { "name": "Kedisan" },
                        { "name": "Buahan" },
                        { "name": "Abangsongan" },
                        { "name": "Suter" },
                        { "name": "Abang Batudinding" },
                        { "name": "Terunyan" },
                        { "name": "Songan A" },
                        { "name": "Songan B" },
                        { "name": "Batur Selatan" },
                        { "name": "Batur Tengah" },
                        { "name": "Batur Utara" },
                        { "name": "Kintamani" },
                        { "name": "Serai" },
                        { "name": "Daup" },
                        { "name": "Awan" },
                        { "name": "Gunungbau" },
                        { "name": "Belanga" },
                        { "name": "Batukaang" },
                        { "name": "Belantih" },
                        { "name": "Catur" },
                        { "name": "Pengejaran" },
                        { "name": "Selulung" },
                        { "name": "Satra" },
                        { "name": "Dausa" },
                        { "name": "Bantang" },
                        { "name": "Sukawana" },
                        { "name": "Kutuh" },
                        { "name": "Subaya" },
                        { "name": "Siakin" },
                        { "name": "Pinggan" },
                        { "name": "Belandingan" }
                    ]
                    }
                ]
                },
                {
                "name": "Kabupaten Karangasem",
                "children": [
                    {
                    "name": "Rendang",
                    "children": [
                        { "name": "Nongan" },
                        { "name": "Rendang" },
                        { "name": "Menanga" },
                        { "name": "Besakih" },
                        { "name": "Pempatan" },
                        { "name": "Pesaban" }
                    ]
                    },
                    {
                    "name": "Sidemen",
                    "children": [
                        { "name": "Tangkup" },
                        { "name": "Talibeng" },
                        { "name": "Sidemen" },
                        { "name": "Sangkan Gunung" },
                        { "name": "Telagatawang" },
                        { "name": "Sinduwati" },
                        { "name": "Tri Eka Buana" },
                        { "name": "Kertha Buana" },
                        { "name": "Lokasari" },
                        { "name": "Wisma Kerta" }
                    ]
                    },
                    {
                    "name": "Manggis",
                    "children": [
                        { "name": "Gegelang" },
                        { "name": "Antiga" },
                        { "name": "Ulakan" },
                        { "name": "Manggis" },
                        { "name": "Nyuh Tebel" },
                        { "name": "Tenganan" },
                        { "name": "Ngis" },
                        { "name": "Selumbung" },
                        { "name": "Padangbai" },
                        { "name": "Antiga Kelod" },
                        { "name": "Pesedahan" },
                        { "name": "Sengkidu" }
                    ]
                    },
                    {
                    "name": "Karangasem",
                    "children": [
                        { "name": "Subagan" },
                        { "name": "Padangkerta" },
                        { "name": "Karangasem" },
                        { "name": "Bugbug" },
                        { "name": "Tumbu" },
                        { "name": "Seraya" },
                        { "name": "Seraya Barat" },
                        { "name": "Seraya Timur" },
                        { "name": "Pertima" },
                        { "name": "Tegalinggah" },
                        { "name": "Bukit" }
                    ]
                    },
                    {
                    "name": "Abang",
                    "children": [
                        { "name": "Ababi" },
                        { "name": "Tiyingtali" },
                        { "name": "Bunutan" },
                        { "name": "Tista" },
                        { "name": "Abang" },
                        { "name": "Pidpid" },
                        { "name": "Datah" },
                        { "name": "Culik" },
                        { "name": "Purwa Kerthi" },
                        { "name": "Kertha Mandala" },
                        { "name": "Laba Sari" },
                        { "name": "Nawa Kerti" },
                        { "name": "Kesimpar" },
                        { "name": "Tri Buana" }
                    ]
                    },
                    {
                    "name": "Bebandem",
                    "children": [
                        { "name": "Bungaya" },
                        { "name": "Budakeling" },
                        { "name": "Bebandem" },
                        { "name": "Sibetan" },
                        { "name": "Jungutan" },
                        { "name": "Bungaya Kangin" },
                        { "name": "Bhuana Giri" },
                        { "name": "Macang" }
                    ]
                    },
                    {
                    "name": "Selat",
                    "children": [
                        { "name": "Muncan" },
                        { "name": "Selat" },
                        { "name": "Duda" },
                        { "name": "Sebudi" },
                        { "name": "Duda Utara" },
                        { "name": "Duda Timur" },
                        { "name": "Peringsari" },
                        { "name": "Amerta Bhuana" }
                    ]
                    },
                    {
                    "name": "Kubu",
                    "children": [
                        { "name": "Ban" },
                        { "name": "Dukuh" },
                        { "name": "Kubu" },
                        { "name": "Tianyar" },
                        { "name": "Tianyar Barat" },
                        { "name": "Tianyar Tengah" },
                        { "name": "Tulamben" },
                        { "name": "Baturinggit" },
                        { "name": "Sukadana" }
                    ]
                    }
                ]
                },
                {
                "name": "Kabupaten Buleleng",
                "children": [
                    {
                    "name": "Gerokgak",
                    "children": [
                        { "name": "Sumberklampok" },
                        { "name": "Pejarakan" },
                        { "name": "Sumberkima" },
                        { "name": "Pemuteran" },
                        { "name": "Banyupoh" },
                        { "name": "Penyabangan" },
                        { "name": "Musi" },
                        { "name": "Sanggalangit" },
                        { "name": "Gerokgak" },
                        { "name": "Patas" },
                        { "name": "Pengulon" },
                        { "name": "Tinga-tinga" },
                        { "name": "Celukanbawang" },
                        { "name": "Tukadsumaga" }
                    ]
                    },
                    {
                    "name": "Seririt",
                    "children": [
                        { "name": "Seririt" },
                        { "name": "Unggahan" },
                        { "name": "Ularan" },
                        { "name": "Ringdikit" },
                        { "name": "Rangdu" },
                        { "name": "Mayong" },
                        { "name": "Gunungsari" },
                        { "name": "Munduk Bestala" },
                        { "name": "Bestala" },
                        { "name": "Kalianget" },
                        { "name": "Joanyar" },
                        { "name": "Tangguwisia" },
                        { "name": "Sulanyah" },
                        { "name": "Bubunan" },
                        { "name": "Patemon" },
                        { "name": "Pengastulan" },
                        { "name": "Lokapaksa" },
                        { "name": "Pangkungparuk" },
                        { "name": "Banjarasem" },
                        { "name": "Kalisada" },
                        { "name": "Umeanyar" }
                    ]
                    },
                    {
                    "name": "Busungbiu",
                    "children": [
                        { "name": "Sepang" },
                        { "name": "Dapdap Putih" },
                        { "name": "Bongancina" },
                        { "name": "Pucaksari" },
                        { "name": "Telaga" },
                        { "name": "Titab" },
                        { "name": "Subuk" },
                        { "name": "Tinggarsari" },
                        { "name": "Kedis" },
                        { "name": "Kekeran" },
                        { "name": "Busungbiu" },
                        { "name": "Pelapuan" },
                        { "name": "Bengkel" },
                        { "name": "Umejero" },
                        { "name": "Sepang Kelod" }
                    ]
                    },
                    {
                    "name": "Banjar",
                    "children": [
                        { "name": "Banyuseri" },
                        { "name": "Tirtasari" },
                        { "name": "Kayuputih" },
                        { "name": "Banyuatis" },
                        { "name": "Gesing" },
                        { "name": "Munduk" },
                        { "name": "Gobleg" },
                        { "name": "Pedawa" },
                        { "name": "Cempaga" },
                        { "name": "Sidetapa" },
                        { "name": "Tampekan" },
                        { "name": "Banjar Tegeha" },
                        { "name": "Banjar" },
                        { "name": "Dencarik" },
                        { "name": "Temukus" },
                        { "name": "Tigawasa" },
                        { "name": "Kaliasem" }
                    ]
                    },
                    {
                    "name": "Sukasada",
                    "children": [
                        { "name": "Sukasada" },
                        { "name": "Pancasari" },
                        { "name": "Wanagiri" },
                        { "name": "Ambengan" },
                        { "name": "Gitgit" },
                        { "name": "Pegayaman" },
                        { "name": "Silangjana" },
                        { "name": "Pegadungan" },
                        { "name": "Padangbulia" },
                        { "name": "Sambangan" },
                        { "name": "Panji" },
                        { "name": "Panji Anom" },
                        { "name": "Tegallinggah" },
                        { "name": "Selat" },
                        { "name": "Kayuputih" }
                    ]
                    },
                    {
                    "name": "Buleleng",
                    "children": [
                        { "name": "Banyuasri" },
                        { "name": "Banjar Tegal" },
                        { "name": "Kendran" },
                        { "name": "Paket Agung" },
                        { "name": "Kampung Singaraja" },
                        { "name": "Liligundi" },
                        { "name": "Beratan" },
                        { "name": "Banyuning" },
                        { "name": "Penarukan" },
                        { "name": "Kampung Kajanan" },
                        { "name": "Astina" },
                        { "name": "Banjar Jawa" },
                        { "name": "Kaliuntu" },
                        { "name": "Kampung Anyar" },
                        { "name": "Kampung Bugis" },
                        { "name": "Banjar Bali" },
                        { "name": "Kampung Baru" },
                        { "name": "Kalibukbuk" },
                        { "name": "Anturan" },
                        { "name": "Tukadmungga" },
                        { "name": "Pemaron" },
                        { "name": "Baktiseraga" },
                        { "name": "Sarimekar" },
                        { "name": "Nagasepaha" },
                        { "name": "Petandakan" },
                        { "name": "Alasangker" },
                        { "name": "Poh Bergong" },
                        { "name": "Jinengdalem" },
                        { "name": "Penglatan" }
                    ]
                    },
                    {
                    "name": "Sawan",
                    "children": [
                        { "name": "Lemukih" },
                        { "name": "Galungan" },
                        { "name": "Sekumpul" },
                        { "name": "Bebetin" },
                        { "name": "Sudaji" },
                        { "name": "Sawan" },
                        { "name": "Menyali" },
                        { "name": "Suwug" },
                        { "name": "Jagaraga" },
                        { "name": "Sinabun" },
                        { "name": "Kerobokan" },
                        { "name": "Sangsit" },
                        { "name": "Bungkulan" },
                        { "name": "Giri Emas" }
                    ]
                    },
                    {
                    "name": "Kubutambahan",
                    "children": [
                        { "name": "Tambakan" },
                        { "name": "Pakisan" },
                        { "name": "Bontihing" },
                        { "name": "Tajun" },
                        { "name": "Tunjung" },
                        { "name": "Depeha" },
                        { "name": "Tamblang" },
                        { "name": "Bulian" },
                        { "name": "Bila" },
                        { "name": "Bengkala" },
                        { "name": "Kubutambahan" },
                        { "name": "Bukti" },
                        { "name": "Mengening" }
                    ]
                    },
                    {
                    "name": "Tejakula",
                    "children": [
                        { "name": "Sembiran" },
                        { "name": "Pacung" },
                        { "name": "Julah" },
                        { "name": "Madenan" },
                        { "name": "Bondalem" },
                        { "name": "Tejakula" },
                        { "name": "Les" },
                        { "name": "Penuktukan" },
                        { "name": "Sambirenteng" },
                        { "name": "Tembok" }
                    ]
                    }
                ]
                },
                {
                "name": "Kota Denpasar",
                "children": [
                    {
                    "name": "Denpasar Selatan",
                    "children": [
                        { "name": "Serangan" },
                        { "name": "Pedungan" },
                        { "name": "Sesetan" },
                        { "name": "Panjer" },
                        { "name": "Renon" },
                        { "name": "Sanur" },
                        { "name": "Sidakarya" },
                        { "name": "Pemogan" },
                        { "name": "Sanur Kaja" },
                        { "name": "Sanur Kauh" }
                    ]
                    },
                    {
                    "name": "Denpasar Timur",
                    "children": [
                        { "name": "Kesiman" },
                        { "name": "Sumerta" },
                        { "name": "Dangin Puri" },
                        { "name": "Penatih" },
                        { "name": "Dangin Puri Kelod" },
                        { "name": "Sumerta Kelod" },
                        { "name": "Kesiman Petilan" },
                        { "name": "Kesiman Kertalangu" },
                        { "name": "Sumerta Kaja" },
                        { "name": "Sumerta Kauh" },
                        { "name": "Penatih Dangin Puri" }
                    ]
                    },
                    {
                    "name": "Denpasar Barat",
                    "children": [
                        { "name": "Dauh Puri" },
                        { "name": "Pemecutan" },
                        { "name": "Padangsambian" },
                        { "name": "Padangsambian Kelod" },
                        { "name": "Pemecutan Kelod" },
                        { "name": "Dauh Puri Kauh" },
                        { "name": "Dauh Puri Kelod" },
                        { "name": "Dauh Puri Kangin" },
                        { "name": "Tegal Harum" },
                        { "name": "Tegal Kertha" },
                        { "name": "Padang Sambian Kaja" }
                    ]
                    },
                    {
                    "name": "Denpasar Utara",
                    "children": [
                        { "name": "Tonja" },
                        { "name": "Ubung" },
                        { "name": "Peguyangan" },
                        { "name": "Dangin Puri Kangin" },
                        { "name": "Dangin Puri Kauh" },
                        { "name": "Dangin Puri Kaja" },
                        { "name": "Pemecutan Kaja" },
                        { "name": "Dauh Puri Kaja" },
                        { "name": "Ubung Kaja" },
                        { "name": "Peguyangan Kaja" },
                        { "name": "Peguyangan Kangin" }
                    ]
                    }
                ]
                }
            ]
        }';

        $data = json_decode($json, true);

        $regency = Location::create([
            'name' => $data['name'],
            'parent_id' => null,
        ]);

        foreach ($data['children'] as $kab) {
            $kabData = Location::create([
                'name' => $kab['name'],
                'parent_id' => $regency->id,
            ]);

            foreach ($kab['children'] as $kec) {
                $kecData = Location::create([
                    'name' => $kec['name'],
                    'parent_id' => $kabData->id,
                ]);

                foreach ($kec['children'] as $desa) {
                    Location::create([
                        'name' => $desa['name'],
                        'parent_id' => $kecData->id,
                    ]);
                }
            }
        }
    }
}