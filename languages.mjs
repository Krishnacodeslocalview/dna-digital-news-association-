export const languageNames = Object.freeze({
  en: 'English', te: 'Telugu', hi: 'Hindi', ta: 'Tamil', kn: 'Kannada',
  ml: 'Malayalam', mr: 'Marathi', bn: 'Bengali', ur: 'Urdu', gu: 'Gujarati'
});

const nativeNames = {
  te: 'తెలుగు', hi: 'हिन्दी', ta: 'தமிழ்', kn: 'ಕನ್ನಡ', ml: 'മലയാളം',
  mr: 'मराठी', bn: 'বাংলা', ur: 'اردو', gu: 'ગુજરાતી'
};

export function populateLanguages(select, firstLabel) {
  select.replaceChildren(new Option(firstLabel, ''));
  for (const [code, name] of Object.entries(languageNames)) {
    const native = nativeNames[code];
    const option = new Option(native ? native + ' (' + name + ')' : name, code);
    option.lang = code;
    select.add(option);
  }
}

export function supportedLanguage(code) {
  return typeof code === 'string' && Object.hasOwn(languageNames, code);
}
