import tempfile
import time
import unittest
from pathlib import Path

from app.errors import EngineError
from app.services.storage import TemporaryStorageManager


class StorageManagerTest(unittest.TestCase):
    def test_cancel_marker_and_expiry_are_local_and_deterministic(self):
        with tempfile.TemporaryDirectory() as root:
            storage = TemporaryStorageManager(root, ttl=300)
            directory = Path(storage.job_directory("job-1"))
            output = directory / "video.mp4"
            output.write_bytes(b"video")

            self.assertEqual(storage.completed_file("job-1"), str(output))
            storage.request_cancel("job-2")
            self.assertTrue(storage.is_cancelled("job-2"))

            output.touch()
            old_time = time.time() - 301
            import os
            os.utime(output, (old_time, old_time))
            with self.assertRaisesRegex(EngineError, "expired"):
                storage.completed_file("job-1")


if __name__ == "__main__":
    unittest.main()
