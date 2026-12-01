"""Cleanup actions for the integration fixture; attempt every restoration independently."""
import functools
import json


def cleanup_site(fixture, posts, snapshot, wp):
    actions = [('remove fixture', functools.partial(fixture.unlink, missing_ok=True))]
    actions += [('delete post ' + post, functools.partial(wp, 'post', 'delete', post, '--force'))
                for post in posts]
    actions += [('restore ' + key, functools.partial(wp, 'option', 'update', key,
                                                   json.dumps(value), '--format=json'))
                for key, value in snapshot.items()]
    errors = []
    for name, action in actions:
        try:
            action()
        except Exception as error:
            errors.append(name + ': ' + str(error))
    return errors
