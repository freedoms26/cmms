"""Fetches the dataset from Laravel and posts the result back. Standard library only."""

import json
import time
import urllib.error
import urllib.parse
import urllib.request

DATASET_PATH = "/api/ml/problem-predictor/dataset"
RESULT_PATH = "/api/ml/problem-predictor/results"
LOOPBACK = {"localhost", "127.0.0.1", "::1"}


class ApiError(RuntimeError):
    pass


def check_base_url(base_url):
    """The token travels in a header, so anything but loopback must be https."""
    parts = urllib.parse.urlparse(base_url)
    if parts.scheme == "https" or (parts.scheme == "http" and parts.hostname in LOOPBACK):
        return base_url.rstrip("/")
    raise ApiError("The API address must start with https:// (http:// is only allowed for localhost).")


def request(method, base_url, path, token, body=None, timeout=300, attempts=3, pause=2):
    data = None if body is None else json.dumps(body, allow_nan=False).encode()
    headers = {"Authorization": f"Bearer {token}", "Accept": "application/json"}
    if data is not None:
        headers["Content-Type"] = "application/json"
    last = None

    for attempt in range(1, attempts + 1):
        call = urllib.request.Request(check_base_url(base_url) + path, data=data, method=method, headers=headers)
        try:
            with urllib.request.urlopen(call, timeout=timeout) as response:
                return json.load(response)
        except urllib.error.HTTPError as error:
            detail = error.read(1500).decode(errors="replace")
            # A 4xx will not change on a retry; a 5xx might.
            if error.code < 500:
                raise ApiError(f"{method} {path} answered {error.code}: {detail}") from None
            last = f"{method} {path} answered {error.code}"
        except (urllib.error.URLError, TimeoutError, ConnectionError) as error:
            last = f"{method} {path} failed: {error}"
        time.sleep(pause * attempt)

    raise ApiError(f"{last} (after {attempts} attempts)")


def fetch_dataset(base_url, token, **options):
    return request("GET", base_url, DATASET_PATH, token, **options)


def publish(base_url, token, result, **options):
    return request("POST", base_url, RESULT_PATH, token, body=result, **options)
