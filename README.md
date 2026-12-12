# synology-nas-wake-on-lan

A Polish Wake-on-LAN dashboard for Synology Web Station. Sign in with a single password, pick a machine and send one UDP magic packet. The NAS needs no router credentials, shell access or extra packages.

<p>
  <img src="docs/login.png" width="30%" alt="Password login">
  <img src="docs/devices.png" width="30%" alt="Device list with wake buttons">
  <img src="docs/shortcut.png" width="30%" alt="One-device shortcut">
</p>

## Setup

Use a supported PHP 8 release with sessions, the filter extension and UDP streams. No build step is required.

1. In a private terminal, change to this directory and run `php setup.php`. Enter a strong password twice. The prompt hides your input. You can run setup on a trusted workstation with PHP or use the versioned PHP CLI on the NAS. Running setup again changes the password, signs out previous sessions on their next request and preserves device settings.
2. Edit **`devices.local.php`**. Setup creates it from [devices.example.php](devices.example.php) if absent. Set each device's display name, destination IPv4 address and wired MAC. Leave an address empty to disable its button. Remove the whole entry to hide it. Keep IDs stable for existing shortcuts.
3. For a local preview run `php -S 127.0.0.1:8080` and open [the login page](http://127.0.0.1:8080/index.php). A configured button sends an actual packet from the machine running PHP.
4. For Web Station, copy `assets/`, `index.php`, `index.html`, `specific.php`, `wake.php`, `app.php`, `config.php`, `devices.example.php` and the two private files `devices.local.php` and `password.local.php` into the PHP site's directory. Back up the old site outside the web root first. Replace the old HTML page, which may take precedence over index.php. Keep Git metadata, setup, documentation, tests, editor backups and obsolete scripts out of the web directory.
5. Give the Web Station PHP worker read access to these files and a writable PHP session directory. Setup creates private files with restrictive permissions. If the CLI and web server use different accounts, grant the web worker read access using the NAS permissions panel. Serve PHP over HTTPS, restrict the site to LAN/VPN clients, disable PHP error display and rate-limit login and API requests at your reverse proxy. Ensure PHP sees the HTTPS scheme for secure session cookies.

The two `*.local.php` files are ignored by Git. Back them up privately. Keep them on the NAS when updating. No login works until a password hash has been set.

## Address selection

The following example assumes the NAS is on `192.168.10.0/24`. All values here are examples.

```php
<?php
return [
    'dom'     => ['name' => 'Dom',     'ip' => '192.168.10.255', 'mac' => '02:00:00:00:00:01'],
    'stacja1' => ['name' => 'STACJA1', 'ip' => '192.168.20.21',  'mac' => '02:00:00:00:00:02'],
];
```

- **Same LAN or VLAN** — use the broadcast address calculated from the actual subnet mask.
- **Routed VPN** — use the remote PC's reserved IP. Ensure the VPN permits UDP from the NAS to that IP on port 9. On the last router directly connected to the PC, keep a permanent ARP mapping so delivery still works when the PC stops answering ARP. A DHCP reservation by itself may leave ARP dynamic.
- **EdgeRouter example** — after confirming the PC's IP and MAC, use the [EdgeOS static ARP command](https://community.ui.com/questions/3ec3fb74-1916-4eb2-a8d3-f2e12e72b300) in configuration mode. For the example above this is `set protocols static arp 192.168.20.21 hwaddr 02:00:00:00:00:02`. Commit, save, exit and check `ip neigh show 192.168.20.21` for the correct MAC and `PERMANENT`.
- **Verification** — test after a long sleep or shutdown. Some adapters ignore unicast packets in some [power states](https://learn.microsoft.com/en-us/intune/configmgr/core/clients/deploy/plan/plan-wake-up-clients). In that case, use a local relay on that LAN. Keep WAN port forwarding disabled.

## Browser links

| URL | Result |
| --- | --- |
| `/` or `index.php` | Password entry, then the device list |
| `index.php?device=dom` | Login if needed, then the button for Dom |
| `specific.php?key=YOUR_ENCODED_PASSWORD&device=stacja1&name=M%C3%B3j%20komputer` | Original shortcut format with an optional display title |
| `index.php?password=YOUR_ENCODED_PASSWORD` | Login directly to the list |

Use URL encoding for every parameter. For example, a literal plus sign is `%2B`. The app also accepts the same parameters on `index.html` with JavaScript and on `wake.php`. A GET request never sends a wake packet. The browser asks for a button press, then redirects after POST so a refresh doesn't repeat the action.

**Prefer links containing only a device ID.** Both `key` and `password` carry the full shared password and grant access to all devices. The app removes credentials from its redirect URL, avoids third-party assets and sets a no-referrer policy. The original URL can still appear in [logs, history or synced bookmarks](https://community.owasp.org/vulnerabilities/Information_exposure_through_query_strings_in_url). Never publish these links. The optional `name` changes the display only. All UDP destinations come from server-side config.

## Existing API

POST the form fields `key` and `device` to `wake.php`. The key is the same password used for login. From an interactive bash or zsh terminal, replace the example hostname and run

```sh
printf 'Password: '
read -rs key
printf '\n'
printf '%s' "$key" | curl --silent --show-error --include \
  --data-urlencode 'key@-' --data-urlencode 'device=stacja1' \
  https://nas.example.invalid/wake.php
unset key
```

HTTP 200 means the NAS accepted the outgoing datagram. The PC may still be asleep. Other responses include 403 for invalid credentials, 404 for an unknown ID, 503 for missing settings and 502 for a failed UDP send.

## Configuration and checks

[config.php](config.php) defines the application salt, the 20-minute idle timeout and UDP port 9. The fixed salt is public. It is mixed into the password with HMAC-SHA-256 before PHP's [password_hash](https://www.php.net/manual/en/function.password-hash.php) adds its own random salt. Run setup again if you change the fixed salt. Browser forms use session cookies and CSRF tokens. The original form API verifies the supplied key independently of the session.

For a random password instead of a prompt, `php setup.php --new-key` or `php wake.php --new-key` **replaces the password** and prints the new value once. Save it privately and update existing clients. To read a password from a secure source, pipe one line into `php setup.php --stdin`.

Run `python3 tests/smoke.py` with PHP on PATH, or set `PHP` to the PHP executable. The test starts an isolated server, creates a temporary password and verifies the 102-byte packet on loopback. It does not load your local configuration.
