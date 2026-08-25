import io,re,sys
php=io.open('public/class-hotel-booking-shortcode.php',encoding='utf-8').read()
js=io.open('public/js/booking-demo.js',encoding='utf-8').read()
block=php[php.index('private static function strings'):]
provided=set(re.findall(r"'([A-Za-z]+)' => __\(", block))
used=set(re.findall(r"text\.([A-Za-z]+)", js))
# text[room.status] tra cuu dong: available/booked/unavailable
used |= {'available','booked','unavailable'}
missing=sorted(used-provided)
unused=sorted(provided-used)
print('Chuoi PHP cung cap :',len(provided))
print('Chuoi JS su dung   :',len(used))
print('Thieu (JS dung, PHP khong co):',missing if missing else 'khong co')
print('Thua (PHP co, JS khong dung) :',unused if unused else 'khong co')
sys.exit(1 if missing else 0)
