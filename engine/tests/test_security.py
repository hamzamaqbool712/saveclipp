import unittest

from app.security import validate_public_url


class UrlSecurityTest(unittest.TestCase):
    def test_rejects_local_hosts(self):
        with self.assertRaises(Exception):
            validate_public_url("http://127.0.0.1/video")

    def test_rejects_credentials_in_url(self):
        with self.assertRaises(Exception):
            validate_public_url("https://user:pass@example.com/video")


if __name__ == "__main__":
    unittest.main()
