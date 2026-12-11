import { languageNames, populateLanguages, supportedLanguage } from './languages.mjs';

const keys = ['Home','About','Members','Board','News','Contact','Admin Login','Rules','Why Join','The SRB',
  'Become a Member','Portals','Stories','Original','Translate','Show translation','Show original',
  'Loading news…','No news has been published yet.','News is temporarily unavailable. Please try again later.',
  'Translation is unavailable. Showing the original article.','Translating…','By'];
const interfaceText = {
  te: ['హోమ్','మా గురించి','సభ్యులు','పాలక మండలి','వార్తలు','సంప్రదించండి','నిర్వాహక లాగిన్','నియమాలు','ఎందుకు చేరాలి','స్వీయ నియంత్రణ సంస్థ','సభ్యత్వం పొందండి','పోర్టళ్లు','కథనాలు','మూలం','అనువదించండి','అనువాదం చూడండి','మూలం చూడండి','వార్తలు లోడ్ అవుతున్నాయి…','ఇంకా వార్తలు ప్రచురించబడలేదు.','వార్తలు ప్రస్తుతం అందుబాటులో లేవు. తర్వాత ప్రయత్నించండి.','అనువాదం అందుబాటులో లేదు. మూల కథనం చూపబడుతోంది.','అనువదిస్తోంది…','రచయిత'],
  hi: ['होम','हमारे बारे में','सदस्य','निदेशक मंडल','समाचार','संपर्क','प्रशासक लॉगिन','नियम','क्यों जुड़ें','स्व-नियामक संस्था','सदस्य बनें','पोर्टल','कहानियाँ','मूल','अनुवाद करें','अनुवाद दिखाएँ','मूल दिखाएँ','समाचार लोड हो रहे हैं…','अभी कोई समाचार प्रकाशित नहीं हुआ है।','समाचार अभी उपलब्ध नहीं हैं। बाद में फिर कोशिश करें।','अनुवाद उपलब्ध नहीं है। मूल लेख दिखाया जा रहा है।','अनुवाद हो रहा है…','लेखक'],
  ta: ['முகப்பு','எங்களைப் பற்றி','உறுப்பினர்கள்','இயக்குநர் குழு','செய்திகள்','தொடர்பு','நிர்வாகி உள்நுழைவு','விதிகள்','ஏன் இணைய வேண்டும்','சுய ஒழுங்குமுறை அமைப்பு','உறுப்பினராகுங்கள்','இணையதளங்கள்','கதைகள்','மூலம்','மொழிபெயர்','மொழிபெயர்ப்பைக் காட்டு','மூலத்தைக் காட்டு','செய்திகள் ஏற்றப்படுகின்றன…','இதுவரை செய்திகள் வெளியிடப்படவில்லை.','செய்திகள் தற்காலிகமாகக் கிடைக்கவில்லை. பிறகு முயலவும்.','மொழிபெயர்ப்பு கிடைக்கவில்லை. மூலக் கட்டுரை காட்டப்படுகிறது.','மொழிபெயர்க்கப்படுகிறது…','ஆசிரியர்'],
  kn: ['ಮುಖಪುಟ','ನಮ್ಮ ಬಗ್ಗೆ','ಸದಸ್ಯರು','ನಿರ್ದೇಶಕ ಮಂಡಳಿ','ಸುದ್ದಿ','ಸಂಪರ್ಕ','ನಿರ್ವಾಹಕರ ಲಾಗಿನ್','ನಿಯಮಗಳು','ಏಕೆ ಸೇರಬೇಕು','ಸ್ವನಿಯಂತ್ರಣ ಸಂಸ್ಥೆ','ಸದಸ್ಯರಾಗಿ','ಪೋರ್ಟಲ್‌ಗಳು','ಕಥೆಗಳು','ಮೂಲ','ಅನುವಾದಿಸಿ','ಅನುವಾದ ತೋರಿಸಿ','ಮೂಲ ತೋರಿಸಿ','ಸುದ್ದಿ ಲೋಡ್ ಆಗುತ್ತಿದೆ…','ಇನ್ನೂ ಯಾವುದೇ ಸುದ್ದಿ ಪ್ರಕಟವಾಗಿಲ್ಲ.','ಸುದ್ದಿ ತಾತ್ಕಾಲಿಕವಾಗಿ ಲಭ್ಯವಿಲ್ಲ. ನಂತರ ಪ್ರಯತ್ನಿಸಿ.','ಅನುವಾದ ಲಭ್ಯವಿಲ್ಲ. ಮೂಲ ಲೇಖನ ತೋರಿಸಲಾಗುತ್ತಿದೆ.','ಅನುವಾದಿಸಲಾಗುತ್ತಿದೆ…','ಲೇಖಕರು'],
  ml: ['മുഖപ്പ്','ഞങ്ങളെക്കുറിച്ച്','അംഗങ്ങൾ','ഡയറക്ടർ ബോർഡ്','വാർത്തകൾ','ബന്ധപ്പെടുക','അഡ്മിൻ ലോഗിൻ','നിയമങ്ങൾ','എന്തിന് ചേരണം','സ്വയംനിയന്ത്രണ സ്ഥാപനം','അംഗമാകുക','പോർട്ടലുകൾ','കഥകൾ','മൂലം','വിവർത്തനം ചെയ്യുക','വിവർത്തനം കാണുക','മൂലം കാണുക','വാർത്തകൾ ലോഡ് ചെയ്യുന്നു…','വാർത്തകളൊന്നും ഇതുവരെ പ്രസിദ്ധീകരിച്ചിട്ടില്ല.','വാർത്തകൾ താൽക്കാലികമായി ലഭ്യമല്ല. പിന്നീട് ശ്രമിക്കുക.','വിവർത്തനം ലഭ്യമല്ല. മൂലലേഖനം കാണിക്കുന്നു.','വിവർത്തനം ചെയ്യുന്നു…','ലേഖകൻ'],
  mr: ['मुख्यपृष्ठ','आमच्याबद्दल','सदस्य','संचालक मंडळ','बातम्या','संपर्क','प्रशासक लॉगिन','नियम','का सामील व्हावे','स्वयंनियामक संस्था','सदस्य व्हा','पोर्टल','कथा','मूळ','भाषांतर करा','भाषांतर दाखवा','मूळ दाखवा','बातम्या लोड होत आहेत…','अद्याप कोणतीही बातमी प्रकाशित झालेली नाही.','बातम्या सध्या उपलब्ध नाहीत. नंतर पुन्हा प्रयत्न करा.','भाषांतर उपलब्ध नाही. मूळ लेख दाखवला आहे.','भाषांतर सुरू आहे…','लेखक'],
  bn: ['প্রচ্ছদ','আমাদের সম্পর্কে','সদস্য','পরিচালনা পর্ষদ','সংবাদ','যোগাযোগ','অ্যাডমিন লগইন','নিয়ম','কেন যোগ দেবেন','স্বনিয়ন্ত্রক সংস্থা','সদস্য হোন','পোর্টাল','গল্প','মূল','অনুবাদ করুন','অনুবাদ দেখুন','মূল দেখুন','সংবাদ লোড হচ্ছে…','এখনও কোনো সংবাদ প্রকাশিত হয়নি।','সংবাদ সাময়িকভাবে পাওয়া যাচ্ছে না। পরে আবার চেষ্টা করুন।','অনুবাদ পাওয়া যাচ্ছে না। মূল নিবন্ধ দেখানো হচ্ছে।','অনুবাদ হচ্ছে…','লেখক'],
  ur: ['صفحۂ اول','ہمارے بارے میں','اراکین','مجلسِ انتظامیہ','خبریں','رابطہ','منتظم لاگ اِن','قواعد','کیوں شامل ہوں','خود ضابطہ ادارہ','رکن بنیں','پورٹلز','کہانیاں','اصل','ترجمہ کریں','ترجمہ دکھائیں','اصل دکھائیں','خبریں لوڈ ہو رہی ہیں…','ابھی کوئی خبر شائع نہیں ہوئی۔','خبریں فی الحال دستیاب نہیں۔ بعد میں دوبارہ کوشش کریں۔','ترجمہ دستیاب نہیں۔ اصل مضمون دکھایا جا رہا ہے۔','ترجمہ ہو رہا ہے…','تحریر'],
  gu: ['મુખપૃષ્ઠ','અમારા વિશે','સભ્યો','સંચાલક મંડળ','સમાચાર','સંપર્ક','એડમિન લૉગિન','નિયમો','શા માટે જોડાવું','સ્વનિયમન સંસ્થા','સભ્ય બનો','પોર્ટલ','વાર્તાઓ','મૂળ','અનુવાદ કરો','અનુવાદ જુઓ','મૂળ જુઓ','સમાચાર લોડ થઈ રહ્યા છે…','હજુ સુધી કોઈ સમાચાર પ્રકાશિત થયા નથી.','સમાચાર હાલમાં ઉપલબ્ધ નથી. પછી ફરી પ્રયાસ કરો.','અનુવાદ ઉપલબ્ધ નથી. મૂળ લેખ બતાવવામાં આવ્યો છે.','અનુવાદ થઈ રહ્યો છે…','લેખક']
};
const aliases = {
  'About Us': 'About', 'Board of Directors': 'Board', 'Contact Us': 'Contact',
  'Why Join DNA': 'Why Join', 'Rules to Join': 'Rules', 'Know the Rules': 'Rules', 'Member Portals': 'Members'
};

const storageKey = 'dna-site-language';
let language = '';
try {
  const saved = localStorage.getItem(storageKey);
  if (supportedLanguage(saved)) language = saved;
} catch {
  // The selector still works in the current page when storage is unavailable.
}

export function siteLanguage() { return language; }

export function label(source) {
  return interfaceText[language]?.[keys.indexOf(aliases[source] || source)] || source;
}

const localizedNodes = new Map();
const pageNodes = new Map();
const siteBundles = new Map();
let rendering = 0;

async function localizePage() {
  const version = ++rendering;
  const admin = Boolean(document.getElementById('dashboard'));
  const page = admin ? 'admin' : (location.pathname.split('/').filter(Boolean).at(-1) || 'index').replace(/\.html$/, '');
  const notice = document.getElementById('site-language-status');
  for (const [node, original] of pageNodes) node.textContent = original;
  pageNodes.clear();
  localize();
  document.documentElement.dir = language === 'ur' ? 'rtl' : 'ltr';
  if (notice) notice.textContent = '';
  if (!language || language === 'en' || !document.querySelector('meta[name="dna-backend"][content="laravel"]')) return;
  const selected = language;
  try {
    if (!siteBundles.has(selected)) {
      const endpoint = admin ? '/api/admin/site-translations' : '/api/site-translations';
      siteBundles.set(selected, fetch(endpoint + '?' + new URLSearchParams({ page, language: selected }), {
        headers: { Accept: 'application/json' }
      }).then(response => {
        if (!response.ok) throw new Error();
        return response.json();
      }).catch(error => {
        siteBundles.delete(selected);
        throw error;
      }));
    }
    const bundle = await siteBundles.get(selected);
    if (version !== rendering) return;
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const normalize = value => value.trim().replace(/\s+/g, ' ');
    while (walker.nextNode()) {
      const node = walker.currentNode;
      if (!node.parentElement || node.parentElement.closest('script, style, textarea, .news-article, .site-language-control, .dashboard-toast, [aria-live], [role="status"]')) continue;
      const original = localizedNodes.get(node) || node.textContent;
      const value = bundle[normalize(original)];
      if (typeof value !== 'string') continue;
      pageNodes.set(node, original);
      node.textContent = original.replace(original.trim(), () => value);
    }
  } catch {
    if (version === rendering && notice) notice.textContent = 'Some text is shown in its original language because page translation is unavailable.';
  }
}

function localize() {
  document.documentElement.classList.toggle('localized-nav', Boolean(language && language !== 'en'));
  const elements = document.querySelectorAll('nav a, .breadcrumb a, .breadcrumb span, .footer-col a, [data-site-label]');
  for (const element of elements) {
    const node = [...element.childNodes].find(child => child.nodeType === Node.TEXT_NODE && child.textContent.trim());
    if (!node) continue;
    if (!localizedNodes.has(node)) localizedNodes.set(node, node.textContent);
    const original = localizedNodes.get(node);
    const translated = label(original.trim());
    node.textContent = original.replace(original.trim(), translated);
    if (translated !== original.trim()) {
      element.lang = language;
      element.dir = language === 'ur' ? 'rtl' : 'auto';
    } else {
      element.removeAttribute('lang');
      element.removeAttribute('dir');
    }
  }
}

const select = document.querySelector('#site-language');
const languageCode = document.querySelector('#site-language-code');
if (select && languageCode) {
  populateLanguages(select, 'Original language');
  const updateSelector = () => {
    select.value = language;
    languageCode.textContent = language ? language.toUpperCase() : 'Original';
    select.title = languageNames[language] || 'Original language';
  };
  select.addEventListener('change', () => {
    language = select.value;
    try { localStorage.setItem(storageKey, language); } catch { /* Storage is optional. */ }
    updateSelector();
    localizePage();
    document.dispatchEvent(new Event('dna-language-change'));
  });
  updateSelector();
  const notice = document.createElement('p');
  notice.id = 'site-language-status';
  notice.className = 'site-language-status';
  notice.setAttribute('role', 'status');
  const header = select.closest('.workspace-bar, nav');
  header?.after(notice);
  localizePage();
}
