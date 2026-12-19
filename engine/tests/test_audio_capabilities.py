import unittest
import tempfile
from pathlib import Path
from unittest.mock import patch

from app.errors import EngineError
from app.services.adapters import YtDlpAdapter


class AudioCapabilitiesTest(unittest.TestCase):
    def setUp(self) -> None:
        self.adapter = YtDlpAdapter({"youtube.com"})

    def test_combined_video_audio_stream_is_available_for_mp3(self) -> None:
        result = self.adapter._map_analysis(
            {
                "id": "combined",
                "formats": [
                    {
                        "format_id": "18",
                        "ext": "mp4",
                        "width": 640,
                        "height": 360,
                        "vcodec": "avc1",
                        "acodec": "mp4a.40.2",
                        "abr": 128,
                    }
                ],
            },
            "https://youtube.com/watch?v=combined",
        )

        self.assertTrue(result.audio_available)
        self.assertTrue(result.audio_options)
        self.assertEqual(result.audio_options[0].value, "18")

    def test_separate_audio_stream_is_available_for_mp3(self) -> None:
        result = self.adapter._map_analysis(
            {
                "id": "separate",
                "formats": [
                    {
                        "format_id": "137",
                        "ext": "mp4",
                        "width": 1920,
                        "height": 1080,
                        "vcodec": "avc1",
                        "acodec": "none",
                    },
                    {
                        "format_id": "140",
                        "ext": "m4a",
                        "vcodec": "none",
                        "acodec": "mp4a.40.2",
                        "abr": 128,
                    },
                ],
            },
            "https://youtube.com/watch?v=separate",
        )

        self.assertTrue(result.audio_available)
        self.assertEqual(result.audio_options[0].value, "140")

    def test_combined_stream_with_audio_extension_without_bitrate_is_available_for_mp3(self) -> None:
        result = self.adapter._map_analysis(
            {
                "id": "combined-without-abr",
                "formats": [
                    {
                        "format_id": "18",
                        "ext": "mp4",
                        "width": 640,
                        "height": 360,
                        "vcodec": "avc1",
                        "audio_ext": "m4a",
                    }
                ],
            },
            "https://youtube.com/watch?v=combined-without-abr",
        )

        self.assertTrue(result.audio_available)
        self.assertEqual(result.audio_options[0].value, "18")
        self.assertIsNone(result.audio_options[0].bitrate)

    def test_homepage_result_is_rejected_when_no_individual_media_formats_exist(self) -> None:
        with self.assertRaises(EngineError) as raised:
            self.adapter._map_analysis(
                {"id": "", "extractor_key": "YoutubeTab", "formats": []},
                "https://youtube.com/",
            )

        self.assertEqual(raised.exception.code, "no_usable_formats")

    def test_playlist_items_keep_available_entries_when_another_item_is_restricted(self) -> None:
        available = self.adapter._map_analysis(
            {"id": "available", "title": "Available", "formats": [{"format_id": "18", "height": 360, "vcodec": "avc1", "acodec": "mp4a.40.2"}]},
            "https://youtube.com/watch?v=available",
        )
        with patch.object(self.adapter, "analyze", side_effect=[available, EngineError("Private", "private_video")]):
            items = self.adapter._enrich_playlist_items([
                {"index": 1, "id": "available", "title": "Available", "url": "https://youtube.com/watch?v=available"},
                {"index": 2, "id": "private", "title": "Private", "url": "https://youtube.com/watch?v=private"},
            ])

        self.assertEqual(items[0]["availability_status"], "available")
        self.assertEqual(items[1]["availability_status"], "unavailable")
        self.assertEqual(items[1]["error_code"], "private_video")

    def test_dynamic_mix_is_loaded_as_a_bounded_playlist_snapshot(self) -> None:
        captured = {}

        class FakeYoutubeDL:
            def __init__(self, options):
                captured.update(options)

            def __enter__(self):
                return self

            def __exit__(self, *_args):
                return False

            def extract_info(self, _url, download=False):
                return {"_type": "playlist", "id": "RDGcqpoFCc4NQ", "title": "Current mix", "n_entries": 1, "entries": [{"id": "mix-video", "title": "Mix video"}]}

        class FakeYtDlp:
            YoutubeDL = FakeYoutubeDL

        item = {
            "index": 1,
            "id": "mix-video",
            "title": "Mix video",
            "url": "https://www.youtube.com/watch?v=mix-video",
            "availability_status": "available",
            "video_options": [{"value": "18", "label": "360p"}],
            "audio_options": [],
            "subtitle_options": [],
            "audio_available": True,
        }
        item["metadata"] = self.adapter._map_analysis(
            {"id": "mix-video", "title": "Mix video", "formats": [{"format_id": "18", "height": 360, "vcodec": "avc1", "acodec": "mp4a.40.2"}]},
            "https://www.youtube.com/watch?v=mix-video",
        ).model_dump()
        with patch.object(self.adapter, "_youtube_dl", return_value=FakeYtDlp), patch.object(self.adapter, "_enrich_playlist_items", return_value=[item]):
            result = self.adapter.analyze("https://www.youtube.com/playlist?list=RDGcqpoFCc4NQ")

        self.assertTrue(result.is_playlist)
        self.assertEqual(result.playlist_id, "RDGcqpoFCc4NQ")
        self.assertEqual(captured["playliststart"], 1)
        self.assertEqual(captured["playlistend"], 20)

    def test_seeded_dynamic_mix_retries_with_watch_url_when_playlist_url_is_unviewable(self) -> None:
        calls = []

        class FakeYoutubeDL:
            def __init__(self, _options):
                pass

            def __enter__(self):
                return self

            def __exit__(self, *_args):
                return False

            def extract_info(self, url, download=False):
                calls.append(url)
                if "watch?v=seed-video&list=RDdCmp56tSSmA" not in url:
                    raise Exception("YouTube said: This playlist type is unviewable.")
                return {"_type": "playlist", "id": "RDdCmp56tSSmA", "title": "Current mix", "n_entries": 1, "entries": [{"id": "mix-video", "title": "Mix video"}]}

        class FakeYtDlp:
            YoutubeDL = FakeYoutubeDL

        item = {
            "index": 1,
            "id": "mix-video",
            "title": "Mix video",
            "url": "https://www.youtube.com/watch?v=mix-video",
            "availability_status": "available",
            "video_options": [{"value": "18", "label": "360p"}],
            "audio_options": [],
            "subtitle_options": [],
            "audio_available": True,
        }
        item["metadata"] = self.adapter._map_analysis(
            {"id": "mix-video", "title": "Mix video", "formats": [{"format_id": "18", "height": 360, "vcodec": "avc1", "acodec": "mp4a.40.2"}]},
            "https://www.youtube.com/watch?v=mix-video",
        ).model_dump()
        source_url = "https://www.youtube.com/playlist?list=RDdCmp56tSSmA&v=seed-video"
        with patch.object(self.adapter, "_youtube_dl", return_value=FakeYtDlp), patch.object(self.adapter, "_enrich_playlist_items", return_value=[item]):
            result = self.adapter.analyze(source_url)

        self.assertTrue(result.is_playlist)
        self.assertEqual(result.playlist_id, "RDdCmp56tSSmA")
        self.assertEqual(calls, [source_url, "https://www.youtube.com/watch?v=seed-video&list=RDdCmp56tSSmA"])

    def test_rd_playlist_id_derives_embedded_seed_video_when_v_parameter_is_missing(self) -> None:
        candidates = self.adapter._playlist_candidate_urls("https://www.youtube.com/playlist?list=RDdCmp56tSSmA", "RDdCmp56tSSmA")

        self.assertEqual(candidates, [
            "https://www.youtube.com/playlist?list=RDdCmp56tSSmA",
            "https://www.youtube.com/watch?v=dCmp56tSSmA&list=RDdCmp56tSSmA",
        ])

    def test_unviewable_dynamic_mix_error_is_specific(self) -> None:
        error = self.adapter._analysis_error(Exception("YouTube said: This playlist type is unviewable."))

        self.assertEqual(error.code, "dynamic_mix_unsupported")

    def test_unavailable_video_error_preserves_restriction_code(self) -> None:
        error = self.adapter._analysis_error(Exception("ERROR: [youtube] GIDjosBblXO: This video is unavailable"))

        self.assertEqual(error.code, "restricted_content")

    def test_bot_checkpoint_is_not_reported_as_content_restriction(self) -> None:
        message = "Sign in to confirm you're not a bot. Use --cookies-from-browser to provide authentication."

        analysis_error = self.adapter._analysis_error(Exception(message))
        download_error = self.adapter._download_error(Exception(message))

        self.assertEqual(analysis_error.code, "source_authentication_required")
        self.assertEqual(download_error.code, "source_authentication_required")

    def test_playlist_with_only_unavailable_entries_returns_the_entries(self) -> None:
        class FakeYoutubeDL:
            def __init__(self, _options):
                pass

            def __enter__(self):
                return self

            def __exit__(self, *_args):
                return False

            def extract_info(self, _url, download=False):
                return {"_type": "playlist", "id": "PL-restricted", "title": "Restricted", "n_entries": 1, "entries": [{"id": "private-video", "title": "Private video"}]}

        class FakeYtDlp:
            YoutubeDL = FakeYoutubeDL

        with patch.object(self.adapter, "_youtube_dl", return_value=FakeYtDlp), patch.object(self.adapter, "_enrich_playlist_items", return_value=[{
            "index": 1,
            "id": "private-video",
            "title": "Private video",
            "url": "https://www.youtube.com/watch?v=private-video",
            "availability_status": "unavailable",
            "error_code": "private_video",
            "error_message": "Private or unavailable to this downloader.",
            "video_options": [],
            "audio_options": [],
        }]):
            result = self.adapter.analyze("https://www.youtube.com/playlist?list=PL-restricted")

        self.assertEqual(len(result.playlist_items), 1)
        self.assertEqual(result.playlist_items[0]["availability_status"], "unavailable")

    def test_subtitle_preview_retrieves_utf8_caption_without_media_download(self) -> None:
        adapter = self.adapter

        class FakeYoutubeDL:
            def __init__(self, options):
                self.options = options

            def __enter__(self):
                return self

            def __exit__(self, *_args):
                return False

            def download(self, _urls):
                output_template = str(self.options["outtmpl"])
                output_directory = Path(output_template).parent
                (output_directory / "authorized.en.srt").write_text(
                    "1\n00:00:01,000 --> 00:00:02,000\n\u0645\u0631\u062d\u0628\u0627 SaveClipp\n",
                    encoding="utf-8",
                )

        class FakeYtDlp:
            YoutubeDL = FakeYoutubeDL

        with patch.object(adapter, "_youtube_dl", return_value=FakeYtDlp):
            result = adapter.preview_subtitle("https://youtube.com/watch?v=authorized", "en__manual__srt")

        self.assertEqual(result["extension"], "srt")
        self.assertIn("\u0645\u0631\u062d\u0628\u0627", result["content"])
        self.assertGreater(result["filesize"], 0)

    def test_subtitle_download_converts_retrieved_caption_to_requested_format(self) -> None:
        class FakeYoutubeDL:
            def __init__(self, options):
                self.options = options

            def __enter__(self):
                return self

            def __exit__(self, *_args):
                return False

            def download(self, _urls):
                output_directory = Path(str(self.options["outtmpl"])).parent
                (output_directory / "authorized.en.srt").write_text(
                    "1\n00:00:01,000 --> 00:00:02,000\nHello SaveClipp\n",
                    encoding="utf-8",
                )

        class FakeYtDlp:
            YoutubeDL = FakeYoutubeDL

        with tempfile.TemporaryDirectory() as directory:
            result = self.adapter._download_subtitle(
                FakeYtDlp,
                "https://youtube.com/watch?v=authorized",
                "en__manual__srt",
                "txt",
                directory,
                lambda _event: None,
                False,
            )

            self.assertTrue(Path(result).is_file())
            self.assertEqual(Path(result).read_text(encoding="utf-8"), "Hello SaveClipp\n")

    def test_playlist_page_preserves_global_indices(self) -> None:
        items = self.adapter._playlist_items(
            [{"id": "video-21", "title": "Video 21"}],
            "https://www.youtube.com/playlist?list=PL-authorized",
            20,
        )

        self.assertEqual(items[0]["index"], 21)
        self.assertEqual(items[0]["url"], "https://www.youtube.com/watch?v=video-21")


if __name__ == "__main__":
    unittest.main()
