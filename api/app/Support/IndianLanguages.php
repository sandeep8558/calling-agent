<?php

namespace App\Support;

class IndianLanguages
{
    /**
     * Complete catalog of all 22 Eighth-Schedule Indian Languages + Auto-Detect, Indian English, and Hinglish.
     *
     * @return array<string, array{label: string, region: string, greeting: string}>
     */
    public static function all(): array
    {
        return [
            'Auto-Detect (All Indian Languages)' => [
                'label' => 'Auto-Detect — All Indian Languages (Multilingual)',
                'region' => 'Pan-India',
                'greeting' => 'Namaste {name}! Welcome. You can speak with me in English, Hindi, Marathi, Tamil, Telugu, Gujarati, Bengali, or your preferred Indian language. How may I assist you?',
            ],
            'English / Hinglish' => [
                'label' => 'Hinglish (Hindi + English Mix)',
                'region' => 'Pan-India Urban',
                'greeting' => 'Namaste {name}! Main aapka AI voice assistant bol raha hoon. Bataiye aaj main aapki kya help kar sakta hoon?',
            ],
            'English (India)' => [
                'label' => 'English (India)',
                'region' => 'Pan-India',
                'greeting' => 'Hello {name}! I am calling from the AI Voice Desk. How can I assist you today?',
            ],
            'Hindi (हिन्दी)' => [
                'label' => 'Hindi — हिन्दी',
                'region' => 'North & Central India',
                'greeting' => 'नमस्ते {name} जी! मैं आपका एआई वॉइस असिस्टेंट बोल रहा हूँ। बताइए, आज मैं आपकी क्या सहायता कर सकता हूँ?',
            ],
            'Marathi (मराठी)' => [
                'label' => 'Marathi — मराठी',
                'region' => 'Maharashtra & Goa',
                'greeting' => 'नमस्कार {name}! मी तुमचा एआय व्हॉइस असिस्टंट बोलत आहे. सांगा, आज मी तुम्हाला कशी मदत करू शकतो?',
            ],
            'Gujarati (गुजराती)' => [
                'label' => 'Gujarati — ગુજરાતી',
                'region' => 'Gujarat, Daman & Diu',
                'greeting' => 'નમસ્તે {name}! હું આપનો એઆઈ વોઇસ આસિસ્ટન્ટ બોલી રહ્યો છું. જણાવો, આજે હું આપની શું મદદ કરી શકું?',
            ],
            'Bengali (বাংলা)' => [
                'label' => 'Bengali — বাংলা',
                'region' => 'West Bengal & Tripura',
                'greeting' => 'নমস্কার {name}! আমি আপনার এআই ভয়েস অ্যাসিস্ট্যান্ট বলছি। বলুন, আজ আমি আপনাকে কীভাবে সাহায্য করতে পারি?',
            ],
            'Tamil (தமிழ்)' => [
                'label' => 'Tamil — தமிழ்',
                'region' => 'Tamil Nadu & Puducherry',
                'greeting' => 'வணக்கம் {name}! நான் உங்கள் ஏஐ குரல் உதவியாளர் பேசுகிறேன். இன்று நான் உங்களுக்கு எப்படி உதவ முடியும்?',
            ],
            'Telugu (తెలుగు)' => [
                'label' => 'Telugu — తెలుగు',
                'region' => 'Telangana & Andhra Pradesh',
                'greeting' => 'నమస్కారం {name}! నేను మీ ఏఐ వాయిస్ అసిస్టెంట్ మాట్లాడుతున్నాను. ఈరోజు నేను మీకు ఎలా సహాయం చేయగలను?',
            ],
            'Kannada (ಕನ್ನಡ)' => [
                'label' => 'Kannada — ಕನ್ನಡ',
                'region' => 'Karnataka',
                'greeting' => 'ನಮಸ್ಕಾರ {name}! ನಾನು ನಿಮ್ಮ ಎಐ ವಾಯ್ಸ್ ಅಸಿಸ್ಟೆಂಟ್ ಮಾತನಾಡುತ್ತಿದ್ದೇನೆ. ಇಂದು ನಾನು ನಿಮಗೆ ಹೇಗೆ ಸಹಾಯ ಮಾಡಬಹುದು?',
            ],
            'Malayalam (മലയാളം)' => [
                'label' => 'Malayalam — മലയാളം',
                'region' => 'Kerala & Lakshadweep',
                'greeting' => 'നമസ്കാരം {name}! ഞാൻ നിങ്ങളുടെ എഐ വോയ്സ് അസിസ്റ്റന്റാണ് സംസാരിക്കുന്നത്. ഇന്ന് ഞാൻ നിങ്ങളെ എങ്ങനെ സഹായിക്കണം?',
            ],
            'Punjabi (ਪੰਜਾਬੀ)' => [
                'label' => 'Punjabi — ਪੰਜਾਬੀ',
                'region' => 'Punjab & Chandigarh',
                'greeting' => 'ਸਤ ਸ੍ਰੀ ਅਕਾਲ {name} ਜੀ! ਮੈਂ ਤੁਹਾਡਾ ਏਆਈ ਵੌਇਸ ਅਸਿਸਟੈਂਟ ਬੋਲ ਰਿਹਾ ਹਾਂ। ਦੱਸੋ, ਅੱਜ ਮੈਂ ਤੁਹਾਡੀ ਕੀ ਮਦਦ ਕਰ ਸਕਦਾ ਹਾਂ?',
            ],
            'Odia (ଓଡ଼ିଆ)' => [
                'label' => 'Odia — ଓଡ଼ିଆ',
                'region' => 'Odisha',
                'greeting' => 'ନମସ୍କାର {name}! ମୁଁ ଆପଣଙ୍କର ଏଆଇ ଭଏସ୍ ଆସିଷ୍ଟାଣ୍ଟ କହୁଛି। କୁହନ୍ତୁ, ଆଜି ମୁଁ ଆପଣଙ୍କୁ କିପରି ସାହାଯ୍ୟ କରିପାରିବି?',
            ],
            'Assamese (অসমীয়া)' => [
                'label' => 'Assamese — অসমীয়া',
                'region' => 'Assam & Northeast',
                'greeting' => 'নমস্কাৰ {name}! মই আপোনাৰ এআই ভইচ এচিষ্টেণ্ট কৈ আছোঁ। আজি মই আপোনাক কেনেকৈ সহায় কৰিব পাৰোঁ?',
            ],
            'Urdu (اردو)' => [
                'label' => 'Urdu — اردو',
                'region' => 'Jammu & Kashmir, Telangana, UP',
                'greeting' => 'آداب {name}! میں آپ کا اے آئی وائس اسسٹنٹ بول رہا ہوں۔ بتائیے آج میں آپ کی کیا مدد کر سکتا ہوں؟',
            ],
            'Konkani (कोंकणी)' => [
                'label' => 'Konkani — कोंकणी',
                'region' => 'Goa & Konkan Coast',
                'greeting' => 'देव बरे करूं {name}! हांव तुमचो एआय व्हॉइस असिस्टंट उलयतां. सांगात, आज हांव तुमकां कशी मदत करूं?',
            ],
            'Nepali (नेपाली)' => [
                'label' => 'Nepali — नेपाली',
                'region' => 'Sikkim & Darjeeling',
                'greeting' => 'नमस्ते {name}! म तपाईंको एआई भ्वाइस असिस्टेन्ट बोल्दैछु। आज म तपाईंलाई कसरी सहयोग गर्न सक्छु?',
            ],
            'Maithili (मैथिली)' => [
                'label' => 'Maithili — मैथिली',
                'region' => 'Bihar & Mithila',
                'greeting' => 'प्रणाम {name} जी! हम अहाँक एआई वॉइस असिस्टेंट बोलि रहल छी। बताऊ, आइ हम अहाँक की सहायता कऽ सकैत छी?',
            ],
            'Sindhi (सिन्धी)' => [
                'label' => 'Sindhi — सिन्धी / سنڌي',
                'region' => 'Gujarat, Rajasthan & Maharashtra',
                'greeting' => 'नमस्ते {name}! मां तव्हांजो एआई वॉइस असिस्टेंट गाल्हाईं पियो। अजु मां तव्हांजी छा मदद करे सघां थो?',
            ],
            'Kashmiri (कश्मीरी)' => [
                'label' => 'Kashmiri — کٲشُر / कश्मीरी',
                'region' => 'Jammu & Kashmir',
                'greeting' => 'आदाब {name}! ब छुस तुहुन्द एआई वॉइस असिस्टेंट। वुनिथ, आज करहा ब तुहिन्ज़ क्याह मदद?',
            ],
            'Dogri (डोगरी)' => [
                'label' => 'Dogri — डोगरी',
                'region' => 'Jammu & Himachal',
                'greeting' => 'नमस्ते {name} जी! मैं तुंदा एआई वॉइस असिस्टेंट बोलदा पेआं। दस्सो, अज्ज मैं तुंदी केह् मदद करी सकनां?',
            ],
            'Manipuri / Meitei (মৈতৈলোন্)' => [
                'label' => 'Manipuri (Meitei) — মৈতৈলোন্',
                'region' => 'Manipur',
                'greeting' => 'খুরুমজরি {name}! ঐহাক নহাক্কী এআই ভইস এসিস্তেন্তনি। ঙসি ঐহাক্না করম্না মতেং পাংবা য়াগদগে?',
            ],
            'Bodo (बड़ो)' => [
                'label' => 'Bodo — बड़ो',
                'region' => 'Assam (Bodoland)',
                'greeting' => 'खुलुमबाय {name}! आं नोंथांनि एआइ भइस हेफाजाबगिरि बुंदों। दिनै आं नोंथांखौ माबोरै हेफाजाब होनो हागौ?',
            ],
            'Santali (ᱥᱟᱱᱛᱟᱲᱤ)' => [
                'label' => 'Santali — ᱥᱟᱱᱛᱟᱲᱤ',
                'region' => 'Jharkhand, Odisha & Bengal',
                'greeting' => 'ᱡᱚᱦᱟᱨ {name}! ᱤᱧ ᱫᱚ ᱟᱢᱤᱡ ᱮᱟᱭᱤ ᱵᱷᱚᱭᱮᱥ ᱜᱚᱲᱚᱭᱤᱡ ᱠᱟᱱᱟᱧ᱾ ᱛᱮᱦᱮᱧ ᱪᱮᱫ ᱞᱮᱠᱟᱧ ᱜᱚᱲᱚ ᱫᱟᱲᱮᱭᱟᱢᱟ?',
            ],
            'Sanskrit (संस्कृतम्)' => [
                'label' => 'Sanskrit — संस्कृतम्',
                'region' => 'Classical Pan-India',
                'greeting' => 'नमस्कारः {name}! अहं भवतः एआई ध्वनि-सहायकः अस्मि। कथयतु, अद्य अहं कथं साहाय्यं करवाणि?',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $out = [];
        foreach (static::all() as $key => $meta) {
            $out[$key] = "{$meta['label']} ({$meta['region']})";
        }

        return $out;
    }

    public static function sampleGreeting(string $languageKey): string
    {
        $all = static::all();

        return $all[$languageKey]['greeting'] ?? $all['English / Hinglish']['greeting'];
    }

    public static function normalizeTenDigitPhone(string $rawPhone): string
    {
        $digits = preg_replace('/\D+/', '', $rawPhone);
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }

        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }

    /**
     * Map any detected/selected language string (e.g. "Marathi", "Tamil", "தமிழ்", "मराठी")
     * to its canonical IndianLanguages key, returning null for Auto-Detect or empty values.
     */
    public static function canonicalize(?string $raw): ?string
    {
        $val = trim((string) $raw);
        if ($val === '' || str_contains(strtolower($val), 'auto-detect') || strtolower($val) === 'auto') {
            return null;
        }

        $all = static::all();
        if (isset($all[$val])) {
            return $val;
        }

        $lower = mb_strtolower($val);
        $aliases = [
            'hinglish' => 'English / Hinglish',
            'english' => 'English (India)',
            'indian english' => 'English (India)',
            'hindi' => 'Hindi (हिन्दी)',
            'हिन्दी' => 'Hindi (हिन्दी)',
            'हिंदी' => 'Hindi (हिन्दी)',
            'marathi' => 'Marathi (मराठी)',
            'मराठी' => 'Marathi (मराठी)',
            'gujarati' => 'Gujarati (गुजराती)',
            'ગુજરાતી' => 'Gujarati (गुजराती)',
            'bengali' => 'Bengali (বাংলা)',
            'bangla' => 'Bengali (বাংলা)',
            'বাংলা' => 'Bengali (বাংলা)',
            'tamil' => 'Tamil (தமிழ்)',
            'தமிழ்' => 'Tamil (தமிழ்)',
            'telugu' => 'Telugu (తెలుగు)',
            'తెలుగు' => 'Telugu (తెలుగు)',
            'kannada' => 'Kannada (ಕನ್ನಡ)',
            'ಕನ್ನಡ' => 'Kannada (ಕನ್ನಡ)',
            'malayalam' => 'Malayalam (മലയാളം)',
            'മലയാളം' => 'Malayalam (മലയാളം)',
            'punjabi' => 'Punjabi (ਪੰਜਾਬੀ)',
            'ਪੰਜਾਬੀ' => 'Punjabi (ਪੰਜਾਬੀ)',
            'odia' => 'Odia (ଓଡ଼ିଆ)',
            'oriya' => 'Odia (ଓଡ଼ିଆ)',
            'assamese' => 'Assamese (অসমীয়া)',
            'urdu' => 'Urdu (اردو)',
            'اردو' => 'Urdu (اردو)',
            'konkani' => 'Konkani (कोंकणी)',
            'nepali' => 'Nepali (नेपाली)',
            'maithili' => 'Maithili (मैथिली)',
            'sindhi' => 'Sindhi (सिन्धी)',
            'kashmiri' => 'Kashmiri (कश्मीरी)',
            'dogri' => 'Dogri (डोगरी)',
            'manipuri' => 'Manipuri / Meitei (মৈতৈলোন্)',
            'meitei' => 'Manipuri / Meitei (মৈতৈলোন্)',
            'bodo' => 'Bodo (बड़ो)',
            'santali' => 'Santali (ᱥᱟᱱᱛᱟᱲᱤ)',
            'sanskrit' => 'Sanskrit (संस्कृतम्)',
        ];

        foreach ($aliases as $needle => $canonical) {
            if ($lower === $needle || str_contains($lower, $needle)) {
                return $canonical;
            }
        }

        return null;
    }

    /**
     * Recall a customer's previously selected/locked language by their 10-digit phone number
     * so all future inbound, outbound, and rescheduled calls automatically use the same language.
     */
    public static function recallForPhone(string $rawPhone): ?string
    {
        $mobile10 = static::normalizeTenDigitPhone($rawPhone);
        if (strlen($mobile10) !== 10) {
            return null;
        }

        $contactLang = \App\Models\Contact::query()
            ->where('phone', 'like', "%{$mobile10}")
            ->whereNotNull('preferred_language')
            ->where('preferred_language', '!=', '')
            ->orderByDesc('updated_at')
            ->value('preferred_language');

        if ($canon = static::canonicalize($contactLang)) {
            return $canon;
        }

        $lastCallLang = \App\Models\CallLog::query()
            ->where('phone_number', 'like', "%{$mobile10}")
            ->whereNotNull('language')
            ->where('language', '!=', '')
            ->where('language', 'not like', '%Auto-Detect%')
            ->orderByDesc('id')
            ->value('language');

        return static::canonicalize($lastCallLang);
    }

    /**
     * Permanently persist a customer's selected language by 10-digit phone number
     * and propagate it to any pending/scheduled future calls for that phone number.
     */
    public static function rememberForPhone(
        string $rawPhone,
        ?string $rawLanguage,
        ?string $customerName = null,
        ?int $crmClientId = null
    ): ?string {
        $mobile10 = static::normalizeTenDigitPhone($rawPhone);
        $canonical = static::canonicalize($rawLanguage);

        if (strlen($mobile10) !== 10 || ! $canonical) {
            return null;
        }

        $contact = \App\Models\Contact::query()
            ->where('phone', 'like', "%{$mobile10}")
            ->first();

        if ($contact) {
            $updates = ['preferred_language' => $canonical];
            if ($crmClientId && ! $contact->crm_client_id) {
                $updates['crm_client_id'] = $crmClientId;
            }
            if ($customerName && ($contact->name === '' || str_starts_with($contact->name, 'Caller '))) {
                $updates['name'] = $customerName;
            }
            $contact->update($updates);
        } else {
            \App\Models\Contact::query()->create([
                'phone' => $mobile10,
                'name' => trim((string) $customerName) ?: "Caller {$mobile10}",
                'preferred_language' => $canonical,
                'crm_client_id' => $crmClientId,
                'tags' => 'Voice Language Profile',
            ]);
        }

        // Ensure any already-scheduled or queued future calls for this customer also use their chosen language!
        \App\Models\CallLog::query()
            ->where('phone_number', 'like', "%{$mobile10}")
            ->whereIn('status', ['scheduled', 'queued'])
            ->update(['language' => $canonical]);

        return $canonical;
    }
}
