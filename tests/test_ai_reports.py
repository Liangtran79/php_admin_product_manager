import re
import sys
import requests

if sys.platform == "win32":
    sys.stdout.reconfigure(encoding="utf-8")

BASE_URL = "http://localhost:8090"

def get_csrf(html):
    m = re.search(r'name=["\']_csrf_token["\']\s+value=["\']([^"\']+)["\']', html)
    return m.group(1) if m else None

def test():
    s = requests.Session()

    # 1. Anonymous access
    r = s.get(f"{BASE_URL}/ai", allow_redirects=False)
    assert r.status_code == 302, f"Expected 302 redirect for anonymous /ai, got {r.status_code}"
    print("PASS: Anonymous /ai redirects to login")

    r = s.get(f"{BASE_URL}/reports", allow_redirects=False)
    assert r.status_code == 302, f"Expected 302 redirect for anonymous /reports, got {r.status_code}"
    print("PASS: Anonymous /reports redirects to login")

    # 2. Login as admin
    r = s.get(f"{BASE_URL}/login")
    csrf = get_csrf(r.text)
    r = s.post(f"{BASE_URL}/login", data={"username": "admin", "password": "admin123", "_csrf_token": csrf}, allow_redirects=True)
    assert r.status_code == 200
    print("PASS: Admin logged in")

    # 3. Admin access /ai
    r = s.get(f"{BASE_URL}/ai")
    assert r.status_code == 200
    assert "Hỏi dữ liệu kho bằng AI" in r.text
    print("PASS: Admin GET /ai returned 200")

    # 4. Admin submit AI question
    csrf = get_csrf(r.text)
    r = s.post(f"{BASE_URL}/ai", data={"question": "Tồn kho theo kho và đơn vị", "_csrf_token": csrf}, allow_redirects=False)
    if r.status_code != 302:
        print("Status code:", r.status_code)
        print("Response text:", r.text[:500])
    assert r.status_code == 302, f"Expected 302 redirect after submitting question, got {r.status_code}"
    loc = r.headers.get("Location", "")
    assert "job_id=" in loc, f"Expected job_id in Location: {loc}"
    job_id = loc.split("job_id=")[1]
    print(f"PASS: Admin POST /ai created job {job_id}")

    # 5. Admin check /ai/status
    r = s.get(f"{BASE_URL}/ai/status?id={job_id}")
    assert r.status_code == 200
    data = r.json()
    assert data["id"] == job_id
    assert data["status"] in ["queued", "running", "succeeded", "failed"]
    print(f"PASS: Admin GET /ai/status returned JSON with status {data['status']}")

    # 6. Admin access /reports
    r = s.get(f"{BASE_URL}/reports")
    assert r.status_code == 200
    assert "Báo cáo tự động & Xuất PDF" in r.text
    print("PASS: Admin GET /reports returned 200")

    # 7. Admin submit report generation
    csrf = get_csrf(r.text)
    r = s.post(f"{BASE_URL}/reports", data={"template": "ton_kho_theo_kho", "_csrf_token": csrf}, allow_redirects=False)
    assert r.status_code == 302
    loc = r.headers.get("Location", "")
    assert "job_id=" in loc
    report_job_id = loc.split("job_id=")[1]
    print(f"PASS: Admin POST /reports created report job {report_job_id}")

    # 8. Check /ai/status for report job
    r = s.get(f"{BASE_URL}/ai/status?id={report_job_id}")
    assert r.status_code == 200
    data = r.json()
    assert data["id"] == report_job_id
    assert data["type"] == "report"
    print(f"PASS: Admin GET /ai/status for report job returned status {data['status']}")

    # 9. Clerk (no permissions) test
    s_clerk = requests.Session()
    r = s_clerk.get(f"{BASE_URL}/login")
    csrf = get_csrf(r.text)
    s_clerk.post(f"{BASE_URL}/login", data={"username": "clerk", "password": "clerk123", "_csrf_token": csrf})
    r = s_clerk.get(f"{BASE_URL}/ai")
    assert r.status_code == 403, f"Expected 403 for clerk /ai, got {r.status_code}"
    print("PASS: Clerk denied /ai (403 Forbidden)")

    r = s_clerk.get(f"{BASE_URL}/reports")
    assert r.status_code == 403, f"Expected 403 for clerk /reports, got {r.status_code}"
    print("PASS: Clerk denied /reports (403 Forbidden)")

    print("\nALL AI & REPORT PIPELINE TESTS PASSED!")

if __name__ == "__main__":
    test()
