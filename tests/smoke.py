"""Run with python3 tests/smoke.py. Uses a disposable PHP server and loopback only."""
import http.client
import os
import re
import secrets
import shutil
import socket
import subprocess
import tempfile
import time
from pathlib import Path
from urllib.parse import urlencode

ROOT = Path(__file__).resolve().parents[1]
PHP = os.getenv("PHP", "php")
PASSWORD = secrets.token_hex(18) + "&+? #"


def run(folder, udp):
    for path in ROOT.glob("*.php"):
        if not path.name.endswith(".local.php"):
            shutil.copyfile(path, folder / path.name)
    config = folder / "config.php"
    port = udp.getsockname()[1]
    src = config.read_text().replace("const WOL_PORT = 9;", f"const WOL_PORT = {port};")
    assert f"const WOL_PORT = {port};" in src
    config.write_text(src)

    def set_password(password):
        subprocess.run([PHP, "setup.php", "--stdin"], cwd=folder, input=password + "\n",
                       check=True, text=True, stdout=subprocess.DEVNULL)
        assert password not in (folder / "password.local.php").read_text()

    set_password(PASSWORD)
    devices = folder / "devices.local.php"
    devices.write_text(devices.read_text().replace("'ip' => '', 'mac' => ''",
                       "'ip' => '127.0.0.1', 'mac' => '02:00:00:00:00:AB'", 1))
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        http_port = sock.getsockname()[1]
    command = [PHP, "-d", f"session.save_path={folder}", "-d", "opcache.enable_cli=0",
               "-S", f"127.0.0.1:{http_port}"]
    server = subprocess.Popen(command, cwd=folder, stderr=subprocess.PIPE, text=True)
    cookie = ""

    def request(url, status=200, data=None):
        nonlocal cookie
        conn = http.client.HTTPConnection("127.0.0.1", http_port, timeout=5)
        conn.request("GET" if data is None else "POST", "/" + url,
                     None if data is None else urlencode(data),
                     {"Cookie": cookie, "Content-Type": "application/x-www-form-urlencoded"})
        res = conn.getresponse()
        body = res.read().decode()
        location = res.getheader("Location", "")
        assert res.status == status, (res.status, body)
        assert res.getheader("Cache-Control") == "no-store"
        assert res.getheader("Referrer-Policy") == "no-referrer"
        assert PASSWORD not in body and "key=" not in location and "password=" not in location
        if res.getheader("Set-Cookie"):
            cookie = res.getheader("Set-Cookie").split(";")[0]
        conn.close()
        return location if status == 303 else body

    def csrf(html):
        return re.search(r'name="csrf" value="([a-f0-9]{64})"', html)[1]

    def no_packet():
        try:
            udp.recvfrom(1024)
        except socket.timeout:
            return
        raise AssertionError("Unexpected wake packet")

    def packet():
        data, address = udp.recvfrom(1024)
        assert address[0] == "127.0.0.1"
        assert data == b"\xff" * 6 + bytes.fromhex("0200000000ab") * 16
        no_packet()

    try:
        for _ in range(100):
            if server.poll() is not None:
                raise RuntimeError("PHP server failed to start")
            try:
                with socket.create_connection(("127.0.0.1", http_port), timeout=0.1):
                    break
            except OSError:
                time.sleep(0.03)
        before = request("index.php")
        assert "STACJA0" not in before and 'type="password"' in before
        request("index.php", 403, {"password": PASSWORD})
        login_page = request(request("index.php", 303, {"password": "bad", "csrf": csrf(before)}))
        assert "Nieprawidłowe hasło" in login_page
        old_cookie = cookie
        body = request(request("index.php", 303, {"password": PASSWORD, "csrf": csrf(login_page)}))
        assert old_cookie != cookie and "STACJA1" in body and body.count("Brak konfiguracji") == 3
        assert "127.0.0.1" not in body and "02:00:00" not in body
        request("wake.php", 403, {"csrf": "oops", "device": "dom"})
        request("wake.php", 403, {"device": "dom"})
        request("wake.php", 403, {"key": "bad", "device": "dom"})
        request("wake.php", 403, {"key[]": PASSWORD, "device": "dom"})
        request("wake.php", 404, {"key": PASSWORD, "device": "unknown"})
        request("wake.php", 503, {"key": PASSWORD, "device": "stacja1"})
        request("wake.php", 405)
        no_packet()
        done = request("wake.php", 303, {"csrf": csrf(body), "device": "dom"})
        packet()
        assert "Wysłano" in request(done)
        assert "Wysłano" not in request(done)
        logout = request("index.php", 303, {"action": "logout", "csrf": csrf(body)})
        assert "STACJA1" not in request(logout)
        shortcut = urlencode({"key": PASSWORD, "device": "dom", "name": 'Pokój <img src=x>'})
        location = request("specific.php?" + shortcut, 303)
        page = request(location)
        assert "Pokój &lt;img src=x&gt;" in page and "STACJA1" not in page
        assert 'value="dom"' in page and 'name="key"' not in page
        no_packet()
        request("wake.php", 200, {"key": PASSWORD, "device": "dom"})
        packet()
        page = request(request("index.php?" + urlencode({"password": PASSWORD}), 303))
        assert "STACJA1" in page
        set_password(secrets.token_hex(12))
        assert "STACJA1" not in request("index.php")
        request("wake.php", 403, {"key": PASSWORD, "device": "dom"})
        no_packet()
    finally:
        server.terminate()
        server.wait(timeout=5)
        log = server.stderr.read()
        assert "Fatal error" not in log and "Warning:" not in log
    print("Passed: login, logout, CSRF, shortcuts, API, packet bytes and password rotation.")


if __name__ == "__main__":
    with tempfile.TemporaryDirectory() as tmp, socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as receiver:
        receiver.bind(("127.0.0.1", 0))
        receiver.settimeout(0.1)
        run(Path(tmp), receiver)
