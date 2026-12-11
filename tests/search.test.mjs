// اختبار البحث والمفضّلة: node tests/search.test.mjs
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const catalog = {
  settings: {}, occasions: [],
  categories: [
    { id: 'bouquets', ar: 'بوكيهات شنيل', en: 'Chenille bouquets' },
    { id: 'lamps', ar: 'أباجورات ورد', en: 'Flower lamps' },
    { id: 'frames', ar: 'براويز بتفاصيلك', en: 'Personalized frames' },
    { id: 'boxes', ar: 'علب هدايا', en: 'Gift boxes' }
  ],
  products: [
    { id: 'tulip', cat: 'bouquets', ar: 'بوكيه توليب', en: 'Tulip bouquet', dAr: 'توليب شنيل بألوان هادية', dEn: 'Chenille tulips in soft colours', price: 400 },
    { id: 'lamp', cat: 'lamps', ar: 'لمبة أباجورة', en: 'Bedside lamp', dAr: 'إضاءة دافية للسهرة', dEn: 'Warm glow for the evening', price: 900 },
    { id: 'frame', cat: 'frames', ar: 'إطار صورة', en: 'Photo frame', dAr: 'إطار مزيّن بالورد', dEn: 'A frame dressed in flowers', price: 300 },
    { id: 'box', cat: 'boxes', ar: 'بوكس مفتوح', en: 'Open box', dAr: 'علبة بشريط', dEn: 'A box with a ribbon', price: 500 },
    { id: 'gift', cat: 'boxes', ar: 'هدية مغلفة', en: 'Wrapped present', dAr: 'بختم شمع', dEn: 'With a wax seal', price: 600 }
  ]
};
const store = {};
const localStorage = { getItem: k => (k in store ? store[k] : null), setItem: (k, v) => { store[k] = String(v); } };
const win = { FL: { catalog }, localStorage };
const ctx = vm.createContext({ window: win, localStorage, console });
vm.runInContext(readFileSync(resolve(ROOT, 'assets/js/search.js'), 'utf8'), ctx, { filename: 'search.js' });
const FL = win.FL;

let failed = 0;
const t = (name, fn) => { try { fn(); } catch (e) { failed++; console.log(`FAIL ${name}: ${e.message}`); } };
const ids = q => FL.search(q).map(p => p.id).join(',');
const eq = (a, b) => { if (a !== b) throw new Error(`got "${a}", want "${b}"`); };

t('arabic name', () => eq(ids('توليب'), 'tulip'));
t('taa marbuta = haa', () => eq(ids('بوكية'), 'tulip'));
t('english, any case', () => { eq(ids('TULIP'), 'tulip'); eq(ids('tulip'), 'tulip'); });
t('empty', () => eq(FL.search('').length, 0));
t('spaces only', () => eq(FL.search('   ').length, 0));
t('non-string', () => { eq(FL.search(undefined).length, 0); eq(FL.search(null).length, 0); });
t('alef variants', () => { eq(ids('اباجورة'), 'lamp'); eq(ids('أباجوره'), 'lamp'); eq(ids('إباجورة'), 'lamp'); eq(ids('اطار'), 'frame'); eq(ids('آطار'), 'frame'); });
t('no false match', () => eq(ids('صورى'), ''));
t('maqsura query', () => eq(ids('هادى'), 'tulip'));
t('tashkeel stripped', () => eq(ids('تُولِيب'), 'tulip'));
t('tatweel stripped', () => eq(ids('تولـــيب'), 'tulip'));
t('description ar', () => eq(ids('اضاءه'), 'lamp'));
t('description en', () => eq(ids('evening'), 'lamp'));
t('all words must match', () => { eq(ids('توليب شنيل'), 'tulip'); eq(ids('توليب اباجورة'), ''); });
t('no match', () => eq(ids('xyz'), ''));
t('lamba (colloquial) finds the lamp', () => { eq(ids('لمبة'), 'lamp'); eq(ids('لمبه'), 'lamp'); eq(ids('لمبات'), 'lamp'); });
t('category names find their products', () => {
  eq(ids('أباجورات'), 'lamp'); eq(ids('براويز'), 'frame'); eq(ids('بوكيهات'), 'tulip'); eq(ids('شنيل'), 'tulip');
  eq(ids('علب'), 'box,gift'); eq(ids('هدايا'), 'box,gift');
});
t('definite article is ignored', () => { eq(ids('الأباجورة'), 'lamp'); eq(ids('التوليب'), 'tulip'); eq(ids('البرواز'), ''); eq(ids('الاطار'), 'frame'); });
t('english plural and category words', () => { eq(ids('frames'), 'frame'); eq(ids('lamps'), 'lamp'); eq(ids('boxes'), 'box,gift'); eq(ids('bouquets'), 'tulip'); eq(ids('gift boxes'), 'box,gift'); });
t('synonym + second word', () => { eq(ids('لمبة اضاءه'), 'lamp'); eq(ids('هدايا شمع'), 'gift'); eq(ids('لمبة شمع'), ''); });
t('short words keep their ال', () => { eq(FL.normalize('الف'), 'الف'); eq(FL.normalize('الورد'), 'ورد'); });
t('normalize exposed', () => eq(FL.normalize('  أُباجُورة  ٱ '), 'اباجوره ا'));

t('favs start empty', () => { eq(FL.favs.size, 0); });
t('toggleFav adds', () => { eq(FL.toggleFav('tulip'), true); eq(FL.favs.has('tulip'), true); eq(store['fl-favs'], '["tulip"]'); });
t('toggleFav removes', () => { eq(FL.toggleFav('tulip'), false); eq(FL.favs.has('tulip'), false); eq(store['fl-favs'], '[]'); });
t('favs persisted key', () => { FL.toggleFav('lamp'); eq(JSON.parse(store['fl-favs']).join(), 'lamp'); });

t('fav of a discontinued product is ignored', () => {
  FL.favs.add('ghost');
  eq(FL.favProducts().map(p => p.id).join(), 'lamp');
  eq(FL.search('ghost').length, 0);
});

// تخزين تالف ما يكسرش الصفحة
{
  const store2 = { 'fl-favs': '{oops' };
  const ls2 = { getItem: k => store2[k] ?? null, setItem: (k, v) => { store2[k] = v; } };
  const w2 = { FL: { catalog }, localStorage: ls2 };
  vm.runInContext(readFileSync(resolve(ROOT, 'assets/js/search.js'), 'utf8'), vm.createContext({ window: w2, localStorage: ls2, console }));
  t('corrupt storage', () => eq(w2.FL.favs.size, 0));
  store2['fl-favs'] = '[1,"a",null,"b"]';
  const w3 = { FL: { catalog }, localStorage: ls2 };
  vm.runInContext(readFileSync(resolve(ROOT, 'assets/js/search.js'), 'utf8'), vm.createContext({ window: w3, localStorage: ls2, console }));
  t('only string ids kept', () => eq([...w3.FL.favs].join(), 'a,b'));
}

// تخزين محجوب (SecurityError) ما يكسرش البحث والمفضّلة
{
  const blocked = { get localStorage() { throw new Error('SecurityError'); } };
  const w4 = { FL: { catalog } };
  Object.defineProperty(w4, 'localStorage', { get() { throw new Error('SecurityError'); } });
  vm.runInContext(readFileSync(resolve(ROOT, 'assets/js/search.js'), 'utf8'), vm.createContext({ window: w4, console }));
  t('blocked storage: favs empty', () => eq(w4.FL.favs.size, 0));
  t('blocked storage: toggle works in memory', () => { eq(w4.FL.toggleFav('tulip'), true); eq(w4.FL.isFav('tulip'), true); });
}

if (failed) process.exit(1);
console.log('OK');
