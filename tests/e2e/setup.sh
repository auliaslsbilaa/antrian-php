cd /home/claude/proj
mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld
pgrep mariadbd >/dev/null || (setsid nohup mariadbd --user=mysql >/tmp/mariadbd.log 2>&1 </dev/null &)
for i in $(seq 1 20); do mysql -uroot -e "select 1" >/dev/null 2>&1 && break; sleep 1; done
mysql -uroot -e "DROP DATABASE IF EXISTS pelayanan_pajak" && mysql -uroot < database/schema.sql
curl -s -o /dev/null http://127.0.0.1:8099/ || (setsid php -S 127.0.0.1:8099 >/tmp/php.log 2>&1 </dev/null &); sleep 2
B=http://127.0.0.1:8099
tok(){ curl -s -b $1 -c $1 "$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
C=/tmp/c.jar; rm -f $C; T=$(tok $C $B/register.php)
curl -s -b $C -c $C -o /dev/null -d "csrf=$T&name=Agus&nik_npwp=3276011205980007&phone=08123456789&password=rahasia1" $B/register.php
S=/tmp/s.jar; rm -f $S; T=$(tok $S $B/staff-login.php)
curl -s -b $S -c $S -o /dev/null -d "csrf=$T&username=budi.cs&password=cs12345" $B/staff-login.php
# customer ambil tiket online DULU, baru CS bertugas -> status connecting (belum dimulai)
T=$(tok $C "$B/ambil-antrian.php?service=3")
curl -s -b $C -c $C -o /dev/null -d "csrf=$T&service_type_id=3&channel=online" $B/ambil-antrian.php
# customer wajib mengunggah minimal 1 dokumen sebelum bisa terhubung ke CS
printf '%%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%%%EOF\n' > /tmp/dok-uji.pdf
T=$(tok $C "$B/detail-antrian.php?id=1")
curl -s -b $C -c $C -o /dev/null -F "csrf=$T" -F "upload=1" -F "dokumen[]=@/tmp/dok-uji.pdf;type=application/pdf" "$B/detail-antrian.php?id=1"
T=$(tok $S $B/cs/index.php)
curl -s -b $S -c $S -o /dev/null -d "csrf=$T&set_status=available" $B/cs/index.php

echo "=== Gating chat sebelum Mulai Layanan (status connecting) ==="
TC=$(curl -s -b $C $B/detail-antrian.php?id=1 | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
echo -n "customer: panel chat ada? "; curl -s -b $C "$B/detail-antrian.php?id=1" | grep -c 'id="chatBox"'
echo -n "customer: teks petunjuk chat ada? "; curl -s -b $C "$B/detail-antrian.php?id=1" | grep -c "chat akan dibuka otomatis"
echo -n "CS: panel chat ada? "; curl -s -b $S $B/cs/index.php | grep -c 'id="chatBox"'
echo -n "CS: petunjuk 'Mulai Layanan' ada? "; curl -s -b $S $B/cs/index.php | grep -c "Chat dengan customer akan terbuka"
echo -n "POST chat customer saat connecting -> "; curl -s -b $C -H "X-CSRF-Token: $TC" -d "ticket_id=1&as=customer&body=curi+start&after=0" $B/api/chat.php; echo
CT=$(curl -s -b $S $B/cs/index.php | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
echo -n "POST chat CS saat connecting       -> "; curl -s -b $S -H "X-CSRF-Token: $CT" -d "ticket_id=1&as=cs&body=curi+start&after=0" $B/api/chat.php; echo
echo -n "jumlah pesan tersimpan: "; mysql -uroot pelayanan_pajak -N -e "select count(*) from messages"
echo "=== api/live.php ==="
echo -n "customer snapshot: "; curl -s -b $C "$B/api/live.php?role=customer" | python3 -c "import sys,json; d=json.load(sys.stdin); t=d['ticket']; print(t['status'], 'chat_open=',t['chat_open'], 'customer_name=',t['customer_name'])"
echo -n "cs snapshot: "; curl -s -b $S "$B/api/live.php?role=cs" | python3 -c "import sys,json; d=json.load(sys.stdin); t=d['ticket']; print(t['status'], 'customer_name=',t['customer_name'], 'call_left=',t['call_seconds_left'])"
echo -n "tanpa login -> "; curl -s -o /dev/null -w "%{http_code}\n" "$B/api/live.php?role=customer"
echo -n "customer minta role=cs -> "; curl -s -b $C -o /dev/null -w "%{http_code}\n" "$B/api/live.php?role=cs"
echo "=== live.js dimuat di semua halaman customer/CS ==="
for p in beranda.php ambil-antrian.php riwayat.php profil.php detail-antrian.php?id=1; do echo -n "$p: "; curl -s -b $C "$B/$p" | grep -c "live.js"; done
for p in cs/index.php cs/riwayat.php staff-password.php; do echo -n "$p (CS): "; curl -s -b $S "$B/$p" | grep -c "live.js"; done
for p in login.php register.php staff-login.php layar.php; do echo -n "$p (publik, tidak boleh ada): "; curl -s "$B/$p" | grep -c "live.js"; done
A=/tmp/a.jar; rm -f $A; T=$(tok $A $B/staff-login.php); curl -s -b $A -c $A -o /dev/null -d "csrf=$T&username=admin&password=admin123" $B/staff-login.php
echo -n "admin/index.php (tidak boleh ada): "; curl -s -b $A $B/admin/index.php | grep -c "live.js"
grep -i "warning\|fatal\|notice" /tmp/php.log | head -3
