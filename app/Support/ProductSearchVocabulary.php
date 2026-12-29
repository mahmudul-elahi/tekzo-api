<?php

namespace App\Support;

/**
 * What customers call each category and brand: everyday words, Banglish, Bangla and spellings
 * too far from the real one for the search engine's typo tolerance. They are indexed with every
 * product of that category or brand, so a word added here works for all of them, alone or with
 * other words ("samsung charjar"). Run scout:import after a change.
 *
 * Categories and brands not listed still match by their own name.
 */
final class ProductSearchVocabulary
{
    private const string PHONE = 'phone, mobile, mobile phone, smartphone, smart phone, cell phone, cellphone, android phone, fone, mobail, mobil, handset, মোবাইল, মোবাইল ফোন, ফোন, স্মার্টফোন, স্মার্ট ফোন, মুঠোফোন';

    private const string LISTENING = 'headset, earpiece, bluetooth headphone, কানের হেডফোন, হেডফোন, ব্লুটুথ হেডফোন';

    private const string EARBUDS = 'earbud, earbuds, airbuds, earbads, earbard, tws, airpod, airpods, airpord, bluetooth earphone, ইয়ারবাড, ইয়ারবাডস, ইয়ার বাডস, এয়ারপডস, এয়ারবাডস, ব্লুটুথ ইয়ারফোন';

    private const string CHARGER = 'charger, charjar, charzer, adapter, adaptor, charger adapter, charging adapter, charger head, charger brick, mobile charger, phone charger, fast charger, চার্জার, এডাপ্টার, অ্যাডাপ্টার, মোবাইল চার্জার, ফাস্ট চার্জার';

    private const string SPEAKER = 'speaker, spekar, speeker, sound box, box speaker, bluetooth speaker, স্পিকার, ব্লুটুথ স্পিকার, সাউন্ড বক্স, বক্স';

    private const string FAN = 'fan, mini fan, hand fan, portable fan, rechargeable fan, charger fan, charging fan, ফ্যান, পাখা, মিনি ফ্যান, চার্জার ফ্যান, হাত পাখা';

    private const string IRON = 'iron, steam iron, istri, istiri, ayron, ইস্ত্রি, আয়রন, আয়রন মেশিন';

    private const string BAG = 'bag, backpack, back pack, ব্যাগ, ব্যাকপ্যাক';

    private const string CASE = 'case, cover, casing, back cover, কভার, কেস, ব্যাক কভার, kabhar, kovar';

    private const string HOLDER = 'holder, stand, mobile holder, phone holder, mobile stand, phone stand, হোল্ডার, স্ট্যান্ড, মোবাইল স্ট্যান্ড, মোবাইল হোল্ডার';

    private const string POWER_STATION = 'power station, generator, ips, ups, portable generator, পাওয়ার স্টেশন, জেনারেটর, আইপিএস';

    private const string TOOTHBRUSH = 'toothbrush, tooth brush, electric toothbrush, টুথব্রাশ, ব্রাশ';

    private const string ROUTER = 'router, routar, wifi, wifi router, pocket router, internet router, রাউটার, ওয়াইফাই, ওয়াইফাই রাউটার';

    private const string CAMERA = 'camera, kamera, ক্যামেরা';

    /**
     * @var array<string, string>
     */
    private const array CATEGORIES = [
        'Smart Phones' => self::PHONE,
        'Galaxy' => self::PHONE.', গ্যালাক্সি',
        'iPhone' => self::PHONE.', iphone, ifone, aifon, aiphone, আইফোন',
        'Pixel' => self::PHONE.', google phone, পিক্সেল',
        'Feature Phone' => self::PHONE.', feature phone, button phone, button mobile, batam phone, keypad phone, বাটন ফোন, বাটন মোবাইল',
        'Tablets' => 'tablet, tab, teblet, pad, ট্যাব, ট্যাবলেট',
        'iPad' => 'ipad, tablet, tab, আইপ্যাড, ট্যাব, ট্যাবলেট',
        'Laptop' => 'laptop, leptop, notebook, computer, ল্যাপটপ, কম্পিউটার',
        'Mac' => 'macbook, laptop, leptop, notebook, computer, ম্যাকবুক, ল্যাপটপ, কম্পিউটার',
        'Monitor' => 'monitor, display, মনিটর',
        'Keyboard' => 'keyboard, kibord, wireless keyboard, কিবোর্ড, কীবোর্ড',
        'Mouse' => 'mouse, maus, wireless mouse, মাউস',
        'E-Reader' => 'e reader, ebook reader, book reader, kindle, ই বুক রিডার',

        'Earbuds' => self::EARBUDS.', '.self::LISTENING,
        'Earphone' => 'earphone, earfone, wired earphone, ইয়ারফোন, এয়ারফোন, '.self::LISTENING,
        'Headphones' => 'headphone, headfone, hedphone, gaming headphone, '.self::LISTENING,
        'Neckband' => 'neckband, neckbend, bluetooth earphone, নেকব্যান্ড, নেক ব্যান্ড, '.self::LISTENING,
        'Headphon Stand' => 'stand, holder',
        'Portable Speakers' => self::SPEAKER,
        'Speakers' => self::SPEAKER,
        'Home Theater' => self::SPEAKER.', home theater, home theatre, soundbar, হোম থিয়েটার, সাউন্ডবার',
        'Sound and Audio System' => self::SPEAKER,
        'Microphone' => 'microphone, mic, wireless mic, maik, মাইক্রোফোন, মাইক',
        'Audio Adapter' => 'audio adapter, audio converter, headphone jack',
        'Portable DAC AMP' => 'dac, amp, amplifier',

        'Smart Watches' => 'watch, smartwatch, smart watch, wach, calling watch, ghori, hat ghori, digital watch, ঘড়ি, হাত ঘড়ি, ওয়াচ, স্মার্ট ওয়াচ, স্মার্টওয়াচ',
        'Smart Band' => 'smart band, band, fitness band, fitness tracker, স্মার্ট ব্যান্ড, ব্যান্ড',
        'Smart Ring' => 'smart ring, ring, স্মার্ট রিং, আংটি',
        'Smart Sunglass' => 'sunglass, smart glass, smart glasses, সানগ্লাস, স্মার্ট চশমা',
        'Watch Strap' => 'strap, belt, band, বেল্ট',
        'Watch Cases' => self::CASE,
        'Virtual Reality' => 'vr, vr box, vr headset, vr glass, ভিআর',

        'Wall Charger' => self::CHARGER.', type c charger, iphone charger',
        'Travel Chargers' => self::CHARGER.', travel adapter',
        'Charging Stations' => self::CHARGER.', charging station',
        'Hybrid Charger' => self::CHARGER,
        'Wireless Charger' => 'wireless charger, magsafe charger, ওয়্যারলেস চার্জার, ওয়ারলেস চার্জার, '.self::CHARGER,
        'Car Charger' => 'car charger, gari charger, garir charger, কার চার্জার, গাড়ির চার্জার, '.self::CHARGER,
        'USB Cable' => 'cable, kebal, kebol, cabal, cord, wire, data cable, charging cable, charger cable, charger cord, usb wire, কেবল, ক্যাবল, ডাটা ক্যাবল, ডাটা কেবল, চার্জার ক্যাবল, তার',
        'Magnetic cable' => 'cable, magnetic cable, charging cable, ক্যাবল',
        'Power Bank' => 'power bank, pawer bank, powar bank, pawar bank, power benk, portable charger, battery pack, পাওয়ার ব্যাংক, পাওয়ার ব্যাঙ্ক, পাওয়ারব্যাংক',
        'Power Stations' => self::POWER_STATION,
        'Portable Solar Panel' => 'solar panel, solar, সোলার, সোলার প্যানেল',
        'Power Strip' => 'power strip, multiplug, multi plug, extension cord, extension board, power socket, malti plug, মাল্টিপ্লাগ, মাল্টি প্লাগ, এক্সটেনশন',
        'Hubs and Docks' => 'hub, usb hub, type c hub, dock, docking station, multiport, হাব',
        'Drive and Enclosures' => 'ssd, hard disk, hard drive, storage, enclosure',

        'Phone Cases' => self::CASE.', phone case, phone cover, mobile cover, mobile case, মোবাইল কভার',
        'Tablet Cases' => self::CASE,
        'Screen Protector' => 'screen protector, glass, glass protector, glass paper, tempered glass, temper glass, temperglass, screen guard, screen glass, গ্লাস, টেম্পার গ্লাস, স্ক্রিন প্রটেক্টর, গ্লাস প্রটেক্টর',
        'Lens Protector' => 'lens protector, camera glass, camera protector',
        'Magsafe Card Holder' => 'card holder, wallet, magsafe wallet',
        'Magsafe Grip' => 'grip, phone grip, pop socket',
        'Stylus Pen' => 'stylus, pen, pencil, touch pen, স্টাইলাস, টাচ পেন',
        'Mobile Mount' => self::HOLDER,
        'Car Mount' => 'car mount, car holder, car phone holder, '.self::HOLDER,
        'Selfie Stand' => 'selfie stick, tripod, সেলফি স্টিক, ট্রাইপড, '.self::HOLDER,
        'Phone Cooler' => 'phone cooler, mobile cooler, cooling fan, মোবাইল কুলার',
        'Smart Trackers' => 'tracker, airtag, air tag, smart tag, gps tracker, gps, ট্র্যাকার, এয়ারট্যাগ',
        'Bluetooth Finder' => 'tracker, finder, key finder, bluetooth tracker, ট্র্যাকার',
        'Gaming' => 'gaming, game, gamepad, controller, game controller, joystick, গেমিং, গেমপ্যাড',
        'Portable Printer' => 'printer, photo printer, প্রিন্টার',

        'Laptop Bag' => self::BAG,
        'Storage Bags' => self::BAG,
        'Bags and Travel' => self::BAG,
        'Luggage' => 'luggage, suitcase, trolley, trolley bag, লাগেজ',
        'Flask' => 'flask, water bottle, bottle, flax, ফ্লাস্ক, পানির বোতল, বোতল',

        'Smart TV' => 'smart tv, tv, television, android tv, টিভি, স্মার্ট টিভি, টেলিভিশন',
        'Smart TV Box' => 'tv box, android tv box, tv stick, tv, টিভি বক্স, টিভি',
        'Router' => self::ROUTER,
        'WiFi and Networking' => self::ROUTER,
        'Wireless USB Adapter' => 'wifi adapter, wifi receiver, usb wifi, lan card',
        'CC TV Camera' => self::CAMERA.', cctv, cctv camera, cc camera, ip camera, wifi camera, security camera, সিসি ক্যামেরা, সিসিটিভি, সিসি টিভি ক্যামেরা',
        'Action Cameras' => self::CAMERA.', action camera, vlog camera, অ্যাকশন ক্যামেরা',
        'Camera' => self::CAMERA,
        'Camera Detector' => 'camera detector, hidden camera finder',
        'Drone' => 'drone, dron, drone camera, camera drone, ড্রোন',

        'Air Fryer' => 'air fryer, air fraier, air frayer, air friar, oil free fryer, এয়ার ফ্রায়ার, এয়ারফ্রায়ার, এয়ার ফ্রাইয়ার',
        'Blender' => 'blender, blander, juicer, juice blender, juice maker, mixer, mixer grinder, grinder, ব্লেন্ডার, জুসার, মিক্সার',
        'Electric Kettle' => 'kettle, electric kettle, ketli, katli, ketly, water heater, tea maker, কেটলি, ইলেকট্রিক কেটলি, ইলেক্ট্রিক কেটলি',
        'Oven' => 'oven, oben, microwave, microwave oven, ওভেন, মাইক্রোওয়েভ, মাইক্রোওয়েভ ওভেন',
        'Cooker' => 'cooker, kukar, rice cooker, electric cooker, multi cooker, pressure cooker, কুকার, রাইস কুকার, প্রেসার কুকার',
        'Coffee Maker' => 'coffee maker, coffee machine, কফি মেকার, কফি মেশিন',
        'Gas Stoves' => 'gas stove, stove, gas burner, chula, chulha, গ্যাসের চুলা, চুলা',
        'Steamer Iron' => self::IRON.', garment steamer, steamer, স্টিমার',
        'Dry Iron' => self::IRON.', dry iron',
        'Washing Machine' => 'washing machine, wash machine, washer, ওয়াশিং মেশিন, কাপড় ধোয়ার মেশিন',
        'Vacuum Cleaner' => 'vacuum cleaner, vacuum, vacum, cleaner, ভ্যাকুয়াম ক্লিনার',
        'Air Purifier' => 'air purifier, এয়ার পিউরিফায়ার',
        'Humidifier' => 'humidifier, হিউমিডিফায়ার',
        'Electric Heater' => 'heater, room heater, electric heater, হিটার, রুম হিটার',
        'Handle Fan' => self::FAN.', neck fan, নেক ফ্যান',
        'Desk Fan' => self::FAN.', table fan, desk fan, টেবিল ফ্যান',
        'Desk Lamp' => 'lamp, light, table lamp, desk lamp, reading light, ল্যাম্প, টেবিল ল্যাম্প, লাইট',
        'Lighting' => 'light, lamp, লাইট',
        'Mosquito Bat' => 'mosquito bat, mosquito killer, moshar bat, mosha marar bat, মশার ব্যাট, মশা মারার ব্যাট',
        'Weight machine' => 'weight machine, weight scale, weighing scale, scale, ojon mapar machine, ওজন মাপার মেশিন, ওজন মেশিন',
        'Thermometers' => 'thermometer, temperature meter, থার্মোমিটার',
        'Water TDS Tester' => 'tds meter, water tester, পানি পরীক্ষা',

        'Trimmer' => 'trimmer, trimar, tremar, tremmer, shaver, shaving machine, hair trimmer, hair cutter, beard trimmer, dari trimmer, ট্রিমার, শেভার, দাড়ি কাটার মেশিন, চুল কাটার মেশিন',
        'Hair Dryer' => 'hair dryer, hair drier, হেয়ার ড্রায়ার',
        'Hair Straightener' => 'hair straightener, straightener, hair straightner, হেয়ার স্ট্রেইটনার',
        'Toothbrush' => self::TOOTHBRUSH,
        'Electric Tooth Brush' => self::TOOTHBRUSH,
        'Water Flosser' => 'water flosser, flosser, teeth cleaner',
    ];

    /**
     * @var array<string, string>
     */
    private const array BRANDS = [
        'apple' => 'এপল, অ্যাপল, আপেল, aple',
        'samsung' => 'samsang, sumsung, স্যামসাং, সামসাং, স্যামসং',
        'xiaomi' => 'mi, xiomi, shaomi, shawmi, siaomi, শাওমি, সাওমি',
        'google' => 'gugol, গুগল',
        'realme' => 'realmi, রিয়েলমি, রিয়েল মি',
        'oppo' => 'opo, অপো',
        'vivo' => 'bibo, ভিভো',
        'iqoo' => 'iq, iqo, আইকিউ',
        'oneplus' => '1plus, 1 plus, ওয়ানপ্লাস, ওয়ান প্লাস',
        'infinix' => 'infinics, ইনফিনিক্স',
        'tecno' => 'techno, tekno, টেকনো',
        'motorola' => 'moto, মটোরোলা, মোটোরোলা, মটো',
        'honor' => 'honour, onor, অনার, অনর',
        'nokia' => 'nokea, নোকিয়া',
        'huawei' => 'huwaei, hawei, huwawe, হুয়াওয়ে',
        'poco' => 'poko, পোকো',
        'nothing' => 'nathing, নাথিং',
        'symphony' => 'simphony, সিম্ফনি, সিম্ফোনি',
        'itel' => 'aitel, আইটেল',
        'lenovo' => 'lenevo, লেনোভো',
        'zte' => 'জেডটিই',
        'oraimo' => 'oremo, oraimu, oraymo, ওরাইমো, অরাইমো',
        // Soundcore is Anker's audio brand; both list "anker", or Soundcore would come first for it
        'anker' => 'anker, ankar, anchor, এ্যাংকার, অ্যাংকার, এংকার, আঙ্কার',
        'soundcore' => 'anker, soundcor, সাউন্ডকোর, সাউন্ড কোর',
        'baseus' => 'beseus, besus, বেসিয়াস, বেসাস',
        'ugreen' => 'ugrin, u green, ইউগ্রিন, ইউ গ্রিন',
        'joyroom' => 'joy room, জয়রুম, জয় রুম',
        'hoco' => 'hoko, হোকো',
        'jbl' => 'j b l, জেবিএল',
        'sony' => 'soni, সনি',
        'qcy' => 'কিউসিওয়াই',
        'awei' => 'awai, আওয়েই',
        'momax' => 'momex, মোম্যাক্স',
        'philips' => 'filips, phillips, philip, ফিলিপস, ফিলিপ্স',
        'panasonic' => 'panasonik, প্যানাসনিক',
        'marshall' => 'marshal, মার্শাল',
        'edifier' => 'এডিফায়ার',
        'ldnio' => 'ldino, এলডিনিও',
        'jisulife' => 'jisu, jisu life, জিসুলাইফ',
        'amazfit' => 'amaz fit, অ্যামাজফিট',
        'fastrack' => 'fast track, ফাস্টট্র্যাক',
        'kieslect' => 'kislect, keslect, কিসলেক্ট',
        'haylou' => 'hylou, halou, হাইলু',
        'mcdodo' => 'mac dodo, ম্যাকডোডো',
        'harman kardon' => 'harman cardon, হারমান কার্ডন',
        'soundpeats' => 'sound peats, সাউন্ডপিটস',
        'tp link' => 'tplink, টিপি লিংক, টিপিলিংক',
        'black shark' => 'ব্ল্যাক শার্ক',
        'dji' => 'ডিজেআই',
        'fitbit' => 'fit bit, ফিটবিট',
        'ecoflow' => 'eco flow, ইকোফ্লো',
        'haier' => 'হায়ার',
        'hp' => 'এইচপি',
    ];

    /**
     * Every extra word a product of this category and brand should be found by. Two-word terms
     * are listed as one word too ("handfan"). Name a category's accessories without the category
     * ("bag", not "laptop bag"), or they rank as high as the category itself.
     */
    public static function keywords(?string $category, ?string $brand): string
    {
        $terms = array_unique([
            ...self::terms(self::CATEGORIES[$category ?? ''] ?? ''),
            ...self::terms(self::BRANDS[mb_strtolower($brand ?? '')] ?? ''),
        ]);

        $joinedTerms = array_map(fn (string $term): string => str_replace([' ', '-'], '', $term), $terms);

        return implode(', ', array_unique([...$terms, ...$joinedTerms]));
    }

    /**
     * Words that are spelled right, so the search engine must not read them as a typo of
     * another one: "hoco" is not "poco" and "mouse" is not "house".
     *
     * @param  iterable<string>  $brandNames
     * @return array<int, string>
     */
    public static function knownWords(iterable $brandNames = []): array
    {
        $words = [];

        foreach ([...self::CATEGORIES, ...self::BRANDS, ...array_keys(self::BRANDS), ...$brandNames] as $terms) {
            foreach (self::terms(mb_strtolower($terms)) as $term) {
                array_push($words, str_replace(' ', '', $term), ...explode(' ', $term));
            }
        }

        return array_values(array_unique(array_filter($words, fn (string $word): bool => mb_strlen($word) > 1)));
    }

    /**
     * @return array<int, string>
     */
    private static function terms(string $list): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', $list))));
    }
}
