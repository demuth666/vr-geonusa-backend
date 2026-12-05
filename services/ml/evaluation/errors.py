"""Evaluation failures that an operator can act on."""


class EvaluationError(ValueError):
    """Raised when a model cannot be evaluated on a dataset in a trustworthy way."""
