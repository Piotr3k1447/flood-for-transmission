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

## Instalacja (sprawdzone na Ubuntu 26.04, Transmission 4.1.1, nginx, PHP 8.5)

Przed instalacją dopasuj:

- folder z torrentami `/mnt/hdd/torrent` w `pobierz.php`, `flood-pobierz.conf` i pliku AppArmor,
- punkt montowania `/mnt/hdd` w `override.conf`,
- sieć `192.168.100.0/24` w `flood-pobierz.conf`.

Z tego folderu, jako root:

```sh
cp -r panel /opt/transmission-for-flood
mkdir -p /usr/share/transmission/web /usr/local/lib/flood-pobierz /etc/systemd/system/transmission-daemon.service.d
cp serwer/php/pobierz.php /usr/local/lib/flood-pobierz/
cp serwer/nginx/flood-pobierz.conf /etc/nginx/snippets/
cp serwer/apparmor/transmission-daemon /etc/apparmor.d/local/
cp serwer/systemd/*.conf /etc/systemd/system/transmission-daemon.service.d/
```

W `/etc/nginx/sites-available/default`, wewnątrz `server { … }` na porcie 80, dopisz:

```nginx
include snippets/flood-pobierz.conf;
```

Następnie:

```sh
nginx -t && systemctl reload nginx
apparmor_parser -r /etc/apparmor.d/transmission
systemctl daemon-reload
systemctl restart transmission-daemon
```

Pliki torrentów muszą być czytelne dla użytkownika `www-data`. Po instalacji odśwież panel przez Ctrl+F5.

## Uwagi

- Panel musi być otwarty przez `http://`, a `/pobierz/` działa na porcie 80 tego samego adresu.
- Aktualizacja motywu z oryginalnego projektu usunie opcję „Download”.

Licencja: taka jak oryginalnego projektu, plik `LICENSE`.
