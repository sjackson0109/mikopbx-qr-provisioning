# MikoPBX QR Provizyonu

ModuleQRProvisioning, kayıtlı çalışan kartına **QR Provizyonu** sekmesi ekler. Sekme açıldığında geçerli tek kullanımlık QR gösterilir. Geçerli kod yoksa yenisi oluşturulur. Yönetici veya softphone profili değişse de her çalışanın tek güncel QR kaydı vardır. **QR’ı yenile** düğmesi bu kaydı değiştirir ve önceki tek kullanımlık kodu geçersiz kılar. Diğer kurulum profillerine modül menüsünden erişilebilir.

## Kurulum ve kullanım

1. **MikoPBX 2026.8.2 veya üzerini** mevcut HTTP veya HTTPS adresinden açın. Modül PHP 8.4 için hazırlandı ve Core 2026.8.2 ile 2026.9.5 üzerinde kontrol edildi.
2. **Modüller → Upload Module** bölümünde `ModuleQRProvisioning.zip` dosyasını yükleyin ve **QR Provizyonu** modülünü etkinleştirin. QR kütüphanesi paketin içindedir.
3. **Çalışanlar** bölümünden kayıtlı bir hesabı açın ve **QR Provizyonu** sekmesine geçin. Telefonun erişebileceği SIP adresini, portu ve taşıma protokolünü kontrol edin. Ayarları değiştirdiyseniz **QR’ı yenile** düğmesini kullanın.
4. Güvenli kurulum için QR kodu ilgili mobil uygulamanın içinden okutun. Groundwire için ekrandaki bilgileri elle girin ve arayan kimliği yöntemini gelişmiş hesap ayarlarından seçin.
5. QR’ı çalışana iletmek için sekmede **E-posta gönder** düğmesini kullanın. MikoPBX’te **Posta ve Bildirimler** altında SMTP ve e-posta bildirimleri etkin olmalı. Gönderim için çalışan kartına kayıtlı adres kullanılır ve geçerli QR, PNG olarak eklenir.

Kurulum bağlantısı, santrali açtığınız HTTP veya HTTPS adresini ve web portunu kullanır. VPN üzerinden HTTP kullanıyorsanız telefonun da bu adrese VPN üzerinden erişebilmesi gerekir. HTTP, kurulum kodunu ve SIP parolasını şifrelemez. SIP adresi ve portu ayrıca seçilebilir.

| Profil | Üretilen veri | Arayan kimliği |
| --- | --- | --- |
| Özel mobil uygulama | Tek kullanımlık HTTP/HTTPS bağlantısı veya doğrudan JSON QR | Dört seçenek, varsayılan P-Preferred-Identity |
| VitalPBX Mobile | Eski `scloc: ` biçiminde doğrudan QR | Uygulanmaz |
| Groundwire | Elle giriş için hesap bilgileri | Groundwire gelişmiş ayarlarında seçilir |
| Linphone | XML döndüren tek kullanımlık HTTP/HTTPS bağlantısı | Uygulanmaz |
| Genel SIP | Parolasız SIP adresi | Uygulanmaz |

VitalPBX biçimi sağlanan Şubat 2023 örneğine dayanır. Groundwire’ın mağaza sürümünde hesap aktaran bir QR biçimi doğrulanamadığı için modül elle kurulum bilgisi verir. Linphone’un belgelenmiş uzaktan kurulum biçimi ilk hesabın ayarlarını değiştirebilir. Canlı santral ve telefon uygulamalarında kurulum denenmedi. [Uyumluluk ve test adımları](docs/COMPATIBILITY.md)

## Güvenlik

Tek kullanımlık QR, ilk başarılı kurulum isteğinde veya SIP parolası değiştiğinde geçersiz olur. Varsayılan süre 24 saattir ve 1–1440 dakika arasında seçilebilir. Doğrudan QR kodun içindeki SIP parolası, parola değiştirilene kadar kullanılabilir. Önizlemeyi temizlemek daha önce indirilmiş dosyaları veya panoyu silmez. Kod iptali, daha önce kurulmuş cihazın SIP parolasını değiştirmez. Modül devre dışı bırakıldığında etkin kodlar iptal edilir. Modül, santral hesaplarını veya PJSIP ayarlarını değiştirmez. [3CX V20 süre referansı](https://www.3cx.de/forum/threads/qr-code-ablaufzeit-v20.121547/)

[API ve uygulama örneği](docs/API.md) · [JSON şeması](docs/provisioning.schema.json) · [İngilizce](README.md)

