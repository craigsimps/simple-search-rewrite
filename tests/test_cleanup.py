"""Failure injection for shared-site cleanup: later restorations must still run."""
import unittest
from cleanup import cleanup_site


class CleanupTest(unittest.TestCase):
    def test_cleanup_continues_after_file_and_post_errors(self):
        class Fixture:
            def unlink(self, **kwargs):
                raise OSError('fixture busy')
        calls = []

        def wp(*args):
            calls.append(args)
            if args[:3] == ('post', 'delete', '1'):
                raise RuntimeError('post delete failed')
        errors = []
        try:
            errors = cleanup_site(Fixture(), ['1', '2'], {'posts_per_page': 10}, wp)
        except Exception:
            pass
        self.assertIn(('post', 'delete', '2', '--force'), calls)
        self.assertIn(('option', 'update', 'posts_per_page', '10', '--format=json'), calls)
        self.assertEqual(len(errors), 2)
        self.assertIn('fixture busy', errors[0])
        self.assertIn('post delete failed', errors[1])


if __name__ == '__main__':
    unittest.main()
