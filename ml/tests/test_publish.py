import json
import threading
from http.server import BaseHTTPRequestHandler, HTTPServer

import pytest

from helpers import raw_dataset
from problem_predictor import __main__ as cli
from problem_predictor import publish

TOKEN = "s3cret-token"


@pytest.fixture
def server():
    state = {"posts": [], "auths": [], "fail_first": 0, "token": TOKEN}

    class Handler(BaseHTTPRequestHandler):
        def log_message(self, *args):
            pass

        def reply(self, code, body):
            data = json.dumps(body).encode()
            self.send_response(code)
            self.send_header("Content-Type", "application/json")
            self.send_header("Content-Length", str(len(data)))
            self.end_headers()
            self.wfile.write(data)

        def handle_any(self, method):
            state["auths"].append(self.headers.get("Authorization"))
            length = int(self.headers.get("Content-Length") or 0)
            body = self.rfile.read(length) if length else b""

            if self.headers.get("Authorization") != f"Bearer {state['token']}":
                return self.reply(401, {"message": "Unauthenticated."})
            if state["fail_first"] > 0:
                state["fail_first"] -= 1
                return self.reply(503, {"message": "busy"})
            if method == "GET":
                return self.reply(200, raw_dataset())
            state["posts"].append(json.loads(body))
            return self.reply(201, {"run_id": 7, "status": "TRAINED"})

        def do_GET(self):
            self.handle_any("GET")

        def do_POST(self):
            self.handle_any("POST")

    httpd = HTTPServer(("127.0.0.1", 0), Handler)
    threading.Thread(target=httpd.serve_forever, daemon=True).start()
    state["url"] = f"http://127.0.0.1:{httpd.server_port}"
    yield state
    httpd.shutdown()


def test_fetches_trains_and_posts_the_result(server, monkeypatch, capsys):
    monkeypatch.setenv("ML_API_TOKEN", TOKEN)

    assert cli.main(["--url", server["url"]]) == 0

    assert server["auths"] == [f"Bearer {TOKEN}"] * 2
    assert len(server["posts"]) == 1
    sent = server["posts"][0]
    assert sent["status"] == "TRAINED" and sent["dataset_rows"] and sent["gate"]["checks"]
    assert "run #7" in capsys.readouterr().out


def test_a_wrong_token_fails_without_echoing_it(server, monkeypatch, capsys):
    monkeypatch.setenv("ML_API_TOKEN", "wrong-token")

    assert cli.main(["--url", server["url"]]) == 1

    err = capsys.readouterr().err
    assert "401" in err and "wrong-token" not in err and TOKEN not in err
    assert server["posts"] == []


def test_dry_run_with_a_file_sends_nothing(server, monkeypatch, tmp_path, capsys):
    path = tmp_path / "dataset.json"
    path.write_text(json.dumps(raw_dataset()))
    monkeypatch.delenv("ML_API_TOKEN", raising=False)

    assert cli.main(["--input", str(path), "--dry-run"]) == 0

    assert server["auths"] == [] and "Status: TRAINED" in capsys.readouterr().out


def test_missing_settings_stop_before_anything_runs(monkeypatch):
    monkeypatch.delenv("ML_API_TOKEN", raising=False)
    monkeypatch.delenv("ML_API_URL", raising=False)

    with pytest.raises(SystemExit) as stop:
        cli.main([])

    assert stop.value.code == 2


def test_plain_http_is_only_for_localhost():
    assert publish.check_base_url("https://pm.example.com/") == "https://pm.example.com"
    assert publish.check_base_url("http://localhost:8000") == "http://localhost:8000"

    with pytest.raises(publish.ApiError):
        publish.check_base_url("http://pm.example.com")


def test_server_errors_are_retried_but_client_errors_are_not(server):
    server["fail_first"] = 2
    assert publish.request("GET", server["url"], publish.DATASET_PATH, TOKEN, pause=0)["schema_version"] == 1

    server["token"] = "other"
    server["auths"].clear()
    with pytest.raises(publish.ApiError):
        publish.request("GET", server["url"], publish.DATASET_PATH, TOKEN, pause=0)
    assert len(server["auths"]) == 1
