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
}
