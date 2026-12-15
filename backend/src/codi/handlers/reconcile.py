"""Tarea programada (EventBridge): conciliación de respaldo y reintento de avisos."""
from .. import context, reconcile


def handler(event=None, _context=None):
    return reconcile.run(context.get_context())
