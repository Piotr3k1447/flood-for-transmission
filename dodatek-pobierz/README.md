# Flood for Transmission z opcją „Download”

Dodaje do menu pod prawym przyciskiem opcję **Download**, która ściąga pliki torrenta z serwera przez przeglądarkę. Jeden plik pobiera się bezpośrednio, kilka jako jeden ZIP. **Download folder** bierze wszystko, co leży w folderze torrenta, także pliki rozpakowane tam później. Bazuje na [flood-for-transmission](https://github.com/johman10/flood-for-transmission), wersja 2.2.1 z 28 grudnia 2026. Wymaga Transmission 4.1 lub nowszego.

Login sprawdza sam Transmission, więc nigdzie nie jest zapisane żadne hasło.

## Co jest w środku

| Folder | Zawartość |
|---|---|
| `panel/` | gotowy motyw z opcją „Download” |
| `serwer/php/` | skrypt, który sprawdza login i wysyła pliki |
| `serwer/nginx/` | adres `/pobierz/`, tylko dla sieci domowej |
| `serwer/apparmor/` | dostęp Transmission do folderu z torrentami |
| `serwer/systemd/` | włączenie motywu i start dopiero po podłączeniu dysku |

Zmiany w kodzie motywu są w `src/`. Folder `panel/` to wynik `npm ci` i `npm run build` (folder `dist`), bez map źródłowych.

## Instalacja

Działa na Ubuntu 26.04 z Transmission 4.1.1, nginx i PHP 8.5. Wszystkie komendy uruchom jako root, np. po `sudo -i`.

### 1. Pakiety i pliki

```sh
apt install transmission-daemon nginx php-fpm git
git clone --depth 1 https://github.com/Piotr3k1447/flood-for-transmission.git /root/flood
cd /root/flood/dodatek-pobierz
```

### 2. Dopasowanie do Twojego serwera

Podaj swój folder z torrentami, punkt montowania dysku i sieć domową. Folder musi obejmować miejsce pobierania ustawione w Transmission. Poniżej są wartości, które już są w plikach:

```sh
FOLDER=/mnt/hdd/torrent
DYSK=/mnt/hdd
SIEC=192.168.100.0/24

sed -i "s|/mnt/hdd/torrent|$FOLDER|g" serwer/php/pobierz.php serwer/nginx/flood-pobierz.conf serwer/apparmor/transmission-daemon
sed -i "s|RequiresMountsFor=/mnt/hdd|RequiresMountsFor=$DYSK|" serwer/systemd/override.conf
sed -i "s|192.168.100.0/24|$SIEC|" serwer/nginx/flood-pobierz.conf
```

### 3. Kopiowanie plików

Jeśli masz już własny plik `/etc/apparmor.d/local/transmission-daemon` albo `override.conf` dla Transmission, dopisz do niego nowe linie zamiast go zastępować.

```sh
mkdir -p /opt/transmission-for-flood /usr/share/transmission/web /usr/local/lib/flood-pobierz /etc/systemd/system/transmission-daemon.service.d
cp -r panel/. /opt/transmission-for-flood/
cp serwer/php/pobierz.php /usr/local/lib/flood-pobierz/
cp serwer/nginx/flood-pobierz.conf /etc/nginx/snippets/
cp serwer/apparmor/transmission-daemon /etc/apparmor.d/local/
cp serwer/systemd/*.conf /etc/systemd/system/transmission-daemon.service.d/
```

### 4. nginx

W `/etc/nginx/sites-available/default`, wewnątrz `server { … }` na porcie 80, dopisz:

```nginx
include snippets/flood-pobierz.conf;
```

### 5. Uruchomienie

```sh
nginx -t && systemctl reload nginx
apparmor_parser -r /etc/apparmor.d/transmission
systemctl daemon-reload
systemctl restart transmission-daemon
```

Otwórz `http://ADRES-SERWERA:9091/transmission/web/`, odśwież stronę przez Ctrl+F5 i kliknij torrent prawym przyciskiem. Przy pierwszym pobraniu przeglądarka zapyta o login i hasło, te same co do panelu.

## Gdy coś nie działa

| Objaw | Co sprawdzić |
|---|---|
| Stary wygląd panelu | Ctrl+F5, potem `systemctl restart transmission-daemon` |
| „403 Forbidden” przy pobieraniu | sieć w `/etc/nginx/snippets/flood-pobierz.conf` |
| „502 Bad Gateway” | czy działa PHP i istnieje `/run/php/php-fpm.sock` |
| „This torrent has no fully downloaded files…” | czy `www-data` może czytać pliki i czy folder w `pobierz.php` jest właściwy |
| Torrenty pokazują „Permission denied” | folder w `/etc/apparmor.d/local/transmission-daemon` |

## Aktualizacja

```sh
cd /root/flood && git pull
cp -r dodatek-pobierz/panel/. /opt/transmission-for-flood/
systemctl restart transmission-daemon
```

## Odinstalowanie

Usuń linię `include snippets/flood-pobierz.conf;` z konfiguracji nginx, potem:

```sh
rm /etc/systemd/system/transmission-daemon.service.d/web-theme.conf
systemctl daemon-reload
systemctl restart transmission-daemon
nginx -t && systemctl reload nginx
```

Wróci standardowy panel Transmission. Dostęp do dysku i start po jego podłączeniu zostają.

## Uwagi

- Panel musi być otwarty przez `http://`, a `/pobierz/` działa na porcie 80 tego samego adresu.
- Motyw pobrany z oryginalnego projektu nie ma tych opcji, więc aktualizuj go stąd.

Licencja: taka jak oryginalnego projektu, plik `LICENSE`.
