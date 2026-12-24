"""Mounted workspace acceptance against synthetic, in-memory HTTP responses only.

Run via npm run test:m4-browser. No live credentials, tenants, or printers.
"""
import base64
import functools
import hashlib
import os
import sys
import threading
import unittest
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import expect, sync_playwright


def fixture_id(number):
    return f"00000000-0000-4000-8000-{number:012d}"


def sample_pdf():
    # A minimal single-page PDF, generated locally, with no personal information.
    objects = [
        b"<< /Type /Catalog /Pages 2 0 R >>",
        b"<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
        b"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 340 500] /Contents 4 0 R >>",
        b"<< /Length 0 >>\nstream\nendstream",
    ]
    pdf = bytearray(b"%PDF-1.4\n")
    offsets = [0]
    for i, obj in enumerate(objects, 1):
        offsets.append(len(pdf))
        pdf.extend(f"{i} 0 obj\n".encode() + obj + b"\nendobj\n")
    xref = len(pdf)
    pdf.extend(f"xref\n0 {len(offsets)}\n0000000000 65535 f \n".encode())
    for offset in offsets[1:]:
        pdf.extend(f"{offset:010d} 00000 n \n".encode())
    pdf.extend(f"trailer\n<< /Size {len(offsets)} /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n".encode())
    return bytes(pdf)


PDF = sample_pdf()
HTML = ('<!doctype html><iframe id="digital-id-pdf" src="data:application/pdf;base64,'
        + base64.b64encode(PDF).decode()
        + '#toolbar=0&amp;navpanes=0&amp;scrollbar=0"></iframe>')


class FixtureApi:
    def __init__(self):
        self.calls = []
        self.errors = []
        self.cards = {}
        self.issues = {}
        self.prints = {}
        self.releases = {}
        self.batches = {}
        self.lose_issue_response = False
        self.block_preview = False
        self.hold_initial = False
        self.pending = []

    def handle(self, route):
        request = route.request
        path = urlsplit(request.url).path
        method = request.method
        headers = request.headers
        scope = headers.get("x-tenant-id", "").removeprefix("fixture-tenant-")
        kind = "staff" if "/operations/" in path else "student"
        root = "/api/v1/operations/staff-digital-id-cards" if kind == "staff" else "/api/v1/sis/digital-id-cards"
        field = "employee_id" if kind == "staff" else "student_id"
        label = "Employee" if kind == "staff" else "Learner"
        number = "EMP-1" if kind == "staff" else "STU-1"
        subject = fixture_id((100 if scope == "b" else 0) + (2 if kind == "staff" else 1))
        template = fixture_id((100 if scope == "b" else 0) + (12 if kind == "staff" else 11))
        card = fixture_id((100 if scope == "b" else 0) + (22 if kind == "staff" else 21))
        render = fixture_id((100 if scope == "b" else 0) + (32 if kind == "staff" else 31))
        qr = f"synthetic-{scope}-{kind}-qr"
        key = headers.get("idempotency-key")
        body = request.post_data_json if method == "POST" else None
        self.calls.append((scope, method, path, key, body))

        def respond(data, status=200):
            route.fulfill(status=status, json=data)

        try:
            assert scope in ("a", "b")
            assert headers["authorization"] == "Bearer fixture-session-" + scope
            assert headers["x-institution-id"] == "fixture-institution-" + scope
            assert headers["x-campus-id"] == "fixture-campus-" + scope
            assert headers.get("x-academic-session-id") == ("fixture-academic-" + scope if kind == "student" else None)
            assert "fixture-session" not in request.url and "synthetic-" not in request.url
            state = self.cards.setdefault((scope, kind), [])
            if self.hold_initial and scope == "a" and path == root and method == "GET":
                self.pending.append(route)
                return
            if method == "GET":
                if path == root:
                    respond({"data": state, "current_page": 1, "last_page": 1})
                elif path.endswith("digital-id-card-templates"):
                    respond({"data": [{"id": template, "version": 1, "locale": "en", "page_profile": "label"}]})
                elif path == "/api/v1/sis/students":
                    respond({"data": [{"id": subject, "attributes": {"status": "active", "given_name": scope.upper(), "family_name": label, "student_number": number}},
                                      {"id": fixture_id(999), "attributes": {"status": "withdrawn", "given_name": "Inactive", "family_name": label, "student_number": "BAD"}}]})
                elif path == "/api/v1/operations/people":
                    respond({"data": {"attributes": {"employees": [{"id": subject, "status": "active", "display_name": scope.upper() + " " + label, "employee_number": number},
                                                                  {"id": fixture_id(998), "status": "offboarded", "display_name": "Inactive Employee", "employee_number": "BAD"}]}}})
                elif path == f"{root}/{card}/renders/{render}/print":
                    if self.block_preview:
                        respond({"message": "internal fixture detail"}, 409)
                    else:
                        route.fulfill(status=200, content_type="text/html; charset=utf-8", body=HTML)
                else:
                    raise AssertionError("Unknown GET endpoint")
                return
            assert method == "POST"
            if path == root + "/qr-verify":
                respond({"valid": body["qr_payload"] == qr and bool(state) and bool(state[0]["qr_released_at"])})
                return
            assert key and len(key) >= 16
            if path == root:
                assert body[field] == subject and body["template_id"] == template
                previous = self.issues.get((scope, kind))
                if previous:
                    assert previous == (key, body), "retry did not preserve issue identity"
                else:
                    self.issues[(scope, kind)] = (key, body)
                    state.append({"id": card, field: subject, "template_id": template, "subject_name": scope.upper() + " " + label,
                                  "subject_number": number, "valid_until": body["valid_until"], "status": "active",
                                  "qr_released_at": None, "created_at": "2026-01-01"})
                if self.lose_issue_response and not previous:
                    respond({}, 502)
                else:
                    respond({"data": state[0], "replayed": bool(previous)}, 200 if previous else 201)
            elif path == f"{root}/{card}/qr-release":
                assert state
                previous = self.releases.setdefault((scope, kind), key)
                assert previous == key
                state[0]["qr_released_at"] = "2026-01-01"
                respond({"data": {"id": card, "qr_payload": qr, "released_at": "2026-01-01"}, "replayed": False})
            elif path == f"{root}/{card}/print":
                assert state[0]["qr_released_at"]
                previous = self.prints.get((scope, kind))
                self.prints[(scope, kind)] = key
                assert previous is None or previous == key
                respond({"data": {"render_id": render, "status": "rendered" if previous else "queued"}, "replayed": bool(previous)}, 200 if previous else 202)
            elif path == root + "/bulk-print":
                assert body == {"card_ids": [card]} and state[0]["qr_released_at"]
                previous = self.batches.get((scope, kind))
                self.batches[(scope, kind)] = key
                assert previous is None or previous == key
                respond({"data": [{"card_id": card, "render_id": render, "status": "rendered" if previous else "queued"}], "replayed": bool(previous)}, 200 if previous else 202)
            else:
                raise AssertionError("Unknown POST endpoint")
        except (AssertionError, KeyError, IndexError) as failure:
            self.errors.append(str(failure) or "fixture contract mismatch")
            respond({}, 500)


class BrowserJourney(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.playwright = sync_playwright().start()
        options = {"headless": True}
        if os.environ.get("M4_CHROMIUM_EXECUTABLE"):
            options["executable_path"] = os.environ["M4_CHROMIUM_EXECUTABLE"]
        try:
            cls.browser = cls.playwright.chromium.launch(**options)
        except Exception:
            cls.playwright.stop()
            raise

    @classmethod
    def tearDownClass(cls):
        cls.browser.close()
        cls.playwright.stop()

    def setUp(self):
        self.context = self.browser.new_context(accept_downloads=True)
        self.addCleanup(self.context.close)
        self.page = self.context.new_page()
        self.fixture = FixtureApi()
        self.page.route("**/api/v1/**", self.fixture.handle)
        self.page.set_default_timeout(8000)
        self.page_errors = []
        self.page.on("pageerror", lambda error: self.page_errors.append(str(error)))

    def tearDown(self):
        self.assertEqual(self.fixture.errors, [])
        self.assertEqual(self.page_errors, [])

    def visit(self, mode=""):
        self.page.goto(self.base + (f"?mode={mode}" if mode else ""))

    def button(self, name):
        return self.page.get_by_role("button", name=name, exact=True)

    def idle(self):
        expect(self.button("Refresh register")).to_be_enabled()

    def exercise(self, kind):
        self.fixture.lose_issue_response = True
        self.visit()
        self.idle()
        if kind == "staff":
            self.button("Staff").click()
            self.idle()
        label = "Staff" if kind == "staff" else "Student"
        expect(self.page.get_by_text("No cards in this register.", exact=True)).to_be_visible()
        expect(self.button("Issue card")).to_be_disabled()
        selector = self.page.get_by_label("Select " + label.lower(), exact=True)
        expect(selector.locator("option")).to_have_count(2)
        selector.select_option(index=1)
        self.page.get_by_label("Approved PDF template").select_option(index=1)
        self.page.get_by_label("Valid until").fill("2099-01-01")
        self.button("Issue card").click()
        expect(self.page.get_by_role("alert")).to_contain_text("502")
        self.idle()
        self.button("Issue card").click()
        expect(self.page.get_by_text("Card issued.", exact=False)).to_be_visible()
        self.idle()
        expect(self.button("Prepare PDF")).to_have_count(0)
        self.button("Release QR").click()
        expect(self.page.get_by_label("Released QR payload")).to_have_value(f"synthetic-a-{kind}-qr")
        self.button("Hide").click()
        expect(self.page.get_by_label("Released QR payload")).to_have_count(0)
        self.page.get_by_label("Scan or paste QR payload").fill(f"synthetic-a-{kind}-qr")
        self.button("Verify QR").click()
        expect(self.page.get_by_text("Valid credential", exact=True)).to_be_visible()
        expect(self.page.get_by_label("Scan or paste QR payload")).to_have_value("")
        self.idle()
        self.button("Prepare PDF").click()
        expect(self.page.get_by_text(" · queued", exact=False)).to_be_visible()
        self.button("Refresh print status").click()
        expect(self.button("Open print view")).to_be_visible()
        self.fixture.block_preview = True
        self.button("Open print view").click()
        expect(self.page.get_by_role("alert")).to_contain_text("release approval")
        expect(self.page.locator("iframe")).to_have_count(0)
        self.fixture.block_preview = False
        self.button("Open print view").click()
        download = self.page.get_by_role("link", name="Download PDF")
        expect(download).to_be_visible()
        blob = download.get_attribute("href")
        self.assertTrue(blob.startswith("blob:"))
        with self.page.expect_download() as receipt:
            download.click()
        self.assertEqual(hashlib.sha256(Path(receipt.value.path()).read_bytes()).digest(), hashlib.sha256(PDF).digest())
        self.button("Close preview").click()
        expect(self.page.locator("iframe")).to_have_count(0)
        self.assertFalse(self.page.evaluate("async url => { try { await fetch(url); return true; } catch { return false; } }", blob))
        self.page.get_by_role("checkbox").check()
        self.button("Print selected (1)").click()
        self.button("Refresh last batch status").click()
        expect(self.button("Open print view")).to_be_visible()
        self.assertEqual(self.page.evaluate("() => [localStorage.length, sessionStorage.length]"), [0, 0])
        self.assertEqual(len(self.fixture.cards[("a", kind)]), 1)
        self.assertEqual(len(self.fixture.issues), 1)
        self.assertEqual(len(self.fixture.prints), 1)
        self.assertEqual(len(self.fixture.batches), 1)
        self.button("Open print view").click()
        new_blob = self.page.get_by_role("link", name="Download PDF").get_attribute("href")
        self.assertTrue(new_blob.startswith("blob:"))
        self.button("Switch synthetic school").click()
        self.idle()
        expect(self.page.get_by_text("No cards in this register.", exact=True)).to_be_visible()
        expect(self.page.get_by_role("link", name="Download PDF")).to_have_count(0)
        self.assertFalse(self.page.evaluate("async url => { try { await fetch(url); return true; } catch { return false; } }", new_blob))

    def test_student(self):
        self.exercise("student")

    def test_staff(self):
        self.exercise("staff")

    def test_read_only_and_denied(self):
        self.visit("reader")
        self.idle()
        expect(self.button("Staff")).to_have_count(0)
        for name in ("Issue card", "Verify QR", "Release QR", "Print selected (0)"):
            expect(self.button(name)).to_have_count(0)
        self.assertTrue(self.fixture.calls)
        self.assertTrue(all(method == "GET" and path.endswith("/digital-id-cards") for _, method, path, _, _ in self.fixture.calls))
        self.fixture.calls.clear()
        self.visit("denied")
        expect(self.page.get_by_text("Digital ID access is restricted.")).to_be_visible()
        self.assertEqual(self.fixture.calls, [])

    def test_school_switch_drops_pending_and_sensitive_state(self):
        self.fixture.hold_initial = True
        with self.page.expect_request(lambda request: request.method == "GET" and urlsplit(request.url).path == "/api/v1/sis/digital-id-cards"):
            self.visit()
        expect(self.page.get_by_text("Working…")).to_be_visible()
        self.button("Switch synthetic school").click()
        self.idle()
        selector = self.page.get_by_label("Select student", exact=True)
        expect(selector.locator("option").last).to_contain_text("B Learner")
        # Respond to the obsolete request if still alive; browsers may already have aborted it.
        for route in self.fixture.pending:
            try:
                route.fulfill(json={"data": [{"id": fixture_id(999), "subject_name": "OBSOLETE", "valid_until": "2099-01-01", "status": "active", "qr_released_at": None}], "current_page": 1, "last_page": 1})
            except Exception:
                pass
        expect(self.page.get_by_text("OBSOLETE", exact=True)).to_have_count(0)
        expect(self.button("Staff")).to_be_enabled()
        self.assertTrue(any(scope == "b" for scope, *_ in self.fixture.calls))


if __name__ == "__main__":
    directory = Path(sys.argv.pop(1)).resolve()
    handler = functools.partial(SimpleHTTPRequestHandler, directory=str(directory))
    with ThreadingHTTPServer(("127.0.0.1", 0), handler) as server:
        thread = threading.Thread(target=server.serve_forever, daemon=True)
        thread.start()
        BrowserJourney.base = f"http://127.0.0.1:{server.server_port}/"
        try:
            unittest.main(verbosity=2)
        finally:
            server.shutdown()
