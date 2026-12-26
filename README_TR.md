# Planlı Yayın (Scheduled Publish)

[English](README.md)

**OJS 3.3.0.x** için genel (generic) eklenti (referans sürüm: 3.3.0-22). OJS 3.4 ve 3.5 için ayrı bir paket vardır.

Planlı Yayın, sayıları ve makaleleri planlanan tarih ve saat gelince kendiliğinden yayınlar. Editör zamanı belirler; gerisini OJS yapar, sunucuda cron kurulumu gerekmez.

## Ne yapar

**Sayılar.** Yayınlanmamış sayının formunda (*Sayılar → Gelecek Sayılar → Düzenle*) cilt, sayı ve yıl alanlarının yanında *Planlı yayın* alanı görünür: tarih takvimden, saat listeden seçilir. Zamanı gelince sayı, bir editör *Sayıyı Yayınla*'ya basıp pencereyi varsayılan ayarlarıyla onaylamış gibi yayınlanır:

- herkese açık tanımlayıcılar (DOI, URN) pencerenin atayacağı gibi atanır;
- gecikmeli açık erişim ilkesi varsa açık erişim tarihi yazılır;
- `IssueGridHandler::publishIssue` kancası çalışır; öteki eklentiler elle yayındaki gibi tepki verir;
- sayı **güncel sayı** olur;
- sayının **Planlandı durumundaki makaleleri yayınlanır**; tarihi boş makale sayının tarihini alır;
- okur bildirimi **OJS'in kendi kuralına** göre gider (pencerenin varsayılanı: açık). Dergide Issue Contributor Notify kurulu ve etkinse, elle yayındaki gibi onun kuralı geçerlidir.

Sayının yayın tarihi, görevin çalıştığı an değil, **planlanan an** olur.

**Makaleler.** İleri bir yayın tarihiyle planlanan makale, tarihi gelince yayınlanır; ama yalnız sayısı yayınlıysa. Yayınlanmamış sayıdaki makale sayıyı bekler; tarihi sayının yayınından sonra olan makale sayıyla birlikte çıkmaz, kendi tarihinde yayınlanır.

**Liste.** Gelecek Sayılar listesine *Planlandı* sütunu gelir: planlanan saat, görev çalışırken *Yayınlanıyor…*, tolerans penceresi geçmişse *Yayınlanmadı!*.

## Sayı formunda planlama

- **Yer:** formun *Tanımlama* bölümünde, cilt, sayı ve yıl alanlarının sağında; dar pencerede o satırın hemen altında.
- **Tarih:** alana tıklayın ve OJS'in takviminden gün seçin. Bugünden önceki günler seçilemez. Alan tarihi derginin tarih biçimiyle gösterir.
- **Saat:** yarım saatte bir saat içeren liste. Tarih seçilince 09:00 gelir; bugün için sıradaki yarım saat gelir ve geçmiş saatler seçilemez. Başka bir saatle kaydedilmiş plan (örneğin 14:10) o saatte kalır: saat listede yer alır, formu kaydetmek planı değiştirmez.
- **Temizle:** iki alanı boşaltır; form kaydedilince plan iptal olur.
- "Bugün" ve "şimdi" tarayıcının değil, OJS kurulumunun saat dilimine göredir. Form saat dilimini yazar.
- Tek kısa cümle her zaman görünür; gerisi (iptal, ilk ziyaret ve tolerans penceresi, güncel sayı, okur bildirimi) *Ayrıntılar* ile açılır. Uyarılar hep görünür: görevler çalışmıyor, sayı yayınlanmadı, sayı yayınlanıyor, ileri tarihli makaleler, saat dilimi ayarlı değil.
- Sunucu her kaydı yeniden denetler: geçerli olmayan ya da gelecekte olmayan tarih ve saat kabul edilmez, form nedenini yazar.
- Takvim ay ve gün adlarını, tarayıcı o dili biliyorsa arayüz dilinde, bilmiyorsa İngilizce gösterir.

## Saat nasıl işlenir

- Tarih ve saat **OJS kurulumunun saat diliminde** girilir ve saklanır (`config.inc.php` içindeki `time_zone`, yoksa PHP'nin dilimi). Form hangisi olduğunu yazar.
- Görevler **OJS'in kendi görev çalıştırıcısıyla** (acron eklentisi), sayfa isteklerinin sonunda, en sık dakikada bir koşar. Planlanan sayı, saatinden sonraki ilk ziyarette, genellikle bir dakika içinde yayınlanır. Cron gerekmez, önerilmez de.
- **Tolerans penceresi** (site ayarı, varsayılan 24 saat): görev geç çalışırsa (ziyaret yok, sunucu kapalı, eklenti kapalı) sayı pencere içinde yine yayınlanır; yayın tarihi planlanan an olur. Daha geç kalınırsa sayı **yayınlanmaz**; form ve liste uyarı gösterir, sayı yeniden planlanabilir ya da elle yayınlanabilir.
- **İptal:** sayı formunda *Temizle*'ye basıp kaydedin. Sayıyı elle yayınlamak da planı iptal eder.
- **Tek yayın:** sayı üzerindeki kilit, çakışan iki koşunun sayıyı iki kez yayınlamasını engeller. Yarıda kalan koşu 30 dakika sonra yeniden denenir.
- **Çalıştırıcı denetimi:** eklentinin görevleri bir saattir çalışmamışsa ya da acron eklentisi kapalıysa sayı formu ve ayar sayfası uyarır. Kurulumdan hemen sonra, ilk koşuya kadar uyarı görünebilir.
- **Sayı yayınlanırken** (birkaç saniye, listede *Yayınlanıyor…*) planı kilitlidir: sayı formu kaydedilebilir, ama tarih ve saat değiştirilemez.
- **Saat dilimi ve cron:** `config.inc.php` içinde `time_zone` yoksa sayı formu ve ayar sayfası bunu söyler. OJS o zaman PHP'nin varsayılanını kullanır; bu, web sunucusuyla komut satırı arasında farklı olabilir. Görevleri bir cron çalıştırıyorsa `time_zone` ayarlayın.
- **Olay günlüğü:** planlı sayıyla yayınlanan makaleler, o editör elle yayınlamış gibi, sayıyı planlayan kullanıcı adına günlüğe yazılır. Kendi tarihinde makale göreviyle yayınlanan makale, görev çalıştırıcısını tetikleyen isteğin kullanıcısı adına yazılır (komut satırında kullanıcı yok); görev günlüğü makaleyi adıyla yazar.
- **Arayüz dili:** eklenti İngilizce, Türkçe ve İspanyolca ile gelir. Başka bir arayüz dilinde ve bir çevirinin eksik bıraktığı metinlerde eklentinin metinleri ham anahtar yerine İngilizce görünür; OJS'in kendi metinleri etkilenmez.

## Gereksinimler

- OJS 3.3.0.x; PHP 7.4–8.2. OJS 3.3.0-22 üzerinde PHP 7.4, 8.1 ve 8.2 ile sınandı.
- OJS ile gelen **acron** eklentisi etkin olmalı: OJS'in görev çalıştırıcısı odur.
- `config.inc.php` değişikliği, veritabanı tablosu, e-posta şablonu gerekmez.

## Kurulum

Site yöneticisi olarak girin, *Web Sitesi → Eklentiler → Yeni eklenti yükle* ile `.tar.gz` paketini yükleyin ve genel eklentiler listesinde **Planlı Yayın**'ı etkinleştirin. Eklenti site genelindedir: bir kez açılır, bütün dergilerde geçerlidir. Tek ayarı (tolerans penceresi) eklentinin *Ayarlar* bağlantısındadır.

Önceki bir sürümden yükseltme: genel eklentiler listesinde eklentinin *Yükselt* eylemini açıp yeni paketi yükleyin (*Yeni eklenti yükle* var olan eklentiyi geri çevirir). Kayıtlı planlar korunur. 1.1.0.0'dan gelindiğinde var olan davranış (tarihi gelen makalelerin yayınlanması) sürer; yeni görevler yükseltmeden sonraki ilk sayfa isteğinde görev listesine girer.

**Eklentiyi kapatmadan ya da kaldırmadan önce,** ileri tarihle *Planlandı* durumunda kalan makaleleri ve planı olan sayıları gözden geçirin: eklenti yokken OJS 3.3 ikisini de yayınlamaz (böyle bir görevi yoktur). Elle yayınlayın ya da tarihleri geçene kadar eklentiyi açık bırakın. Plan, eklenti kapalıyken korunur; eklenti yeniden açılınca tolerans penceresi içindeyse çalışır.

**Yanlış paket.** Bu OJS 3.3 paketi bir OJS 3.4 ya da 3.5 sitesine, ya da OJS 3.4–3.5 paketi bir OJS 3.3 sitesine yüklenirse eklenti listesinde *Scheduled Publish: wrong package* satırı görünür; bu satır etkinleştirilemez ve başka bir şey yapmaz. OJS 3.3'te ayrıca eklentinin sürüm kaydını onarır; böylece doğru paket sonra yine kurulabilir. Satırı silin, sonra doğru paketi *Yeni eklenti yükle* ile yükleyin. Görev çalıştırıcısı eski görevleri hâlâ listeliyorsa acron eklentisinin *Reload Scheduled Tasks* bağlantısını kullanın.

## Eklentiyi kaldırma

Eklentiyi silmek dosyalarını ve sürüm kaydını kaldırır. Geride, zararsız olarak şunlar kalır: `plugin_settings` içindeki site ayarları (`toleranceHours`, `lastRunAt`, `cronTabFlushedFor`; 1.1.0.0 kurulmuş sitelerde ayrıca `cronTabFlushed`), planlı ya da süresi geçmiş sayıların `issue_settings` içindeki planlama alanları (`scheduledPublish` ile başlayan adlar) ve iki görevin `scheduled_tasks` içindeki koşu kayıtları (1.1.0.0'dan ayrıca `lib.pkp.classes.task.PublishSubmissions` satırı). Elle silinebilirler.

Sürümü düşürülmüş bir kopya aynı paketle yeniden kurulduktan sonra eklentinin metinleri `##…##` görünüyorsa veri önbelleğini temizleyin (*Yönetim → Veri Önbelleklerini Temizle*).

## Kim planlar

Planlama sayı formunun parçasıdır; OJS'in kendi yetkisi geçerlidir: sayıyı düzenleyip yayınlayabilen dergi yöneticileri (ve site yöneticileri).

## Günlük

Her koşu OJS'in görev günlüğüne yazar (`files_dir/scheduledTaskLogs/ScheduledPublish*.log`): yayınlanan sayı, planlanan ve gerçekleşen an ile planlayan kullanıcı, kaç makalenin yayınlandığı ya da beklettiği, okur bildiriminin başlangıç satırı (kullanıcı sayısı) ve bitiş satırı (bitiş satırı yoksa koşu yarıda kalmıştır) ve başarısız adımlar.

## Lisans

GNU GPL v3. Bkz. [LICENSE](LICENSE).
