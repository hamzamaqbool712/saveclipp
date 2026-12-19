class EngineError(Exception):
    def __init__(self, message: str, code: str = "engine_error", status_code: int = 422):
        super().__init__(message)
        self.message = message
        self.code = code
        self.status_code = status_code
