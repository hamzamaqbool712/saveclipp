import ipaddress
import socket
from urllib.parse import urlparse

from .errors import EngineError


_BLOCKED_HOSTS = {"localhost", "metadata.google.internal", "metadata", "instance-data"}


def validate_public_url(value: str) -> str:
    parsed = urlparse(value.strip())
    if parsed.scheme not in {"http", "https"} or not parsed.hostname or parsed.username or parsed.password:
        raise EngineError("Enter a public http or https video URL.", "invalid_url")
    if parsed.port not in {None, 80, 443}:
        raise EngineError("That URL uses an unsupported network port.", "invalid_port")

    host = parsed.hostname.rstrip(".").lower()
    if host in _BLOCKED_HOSTS or host.endswith((".localhost", ".local", ".internal")):
        raise EngineError("That URL points to a private or local network address.", "private_network")

    try:
        addresses = {item[4][0] for item in socket.getaddrinfo(host, parsed.port or 443, type=socket.SOCK_STREAM)}
    except socket.gaierror as exc:
        raise EngineError("The video host could not be resolved.", "unresolved_host") from exc
    if not addresses and not _is_ip(host):
        raise EngineError("The video host could not be resolved.", "unresolved_host")
    for address in addresses:
        if _is_private_or_reserved(address):
            raise EngineError("That URL resolves to a private or reserved network address.", "private_network")
    return value.strip()


def _is_ip(value: str) -> bool:
    try:
        ipaddress.ip_address(value)
        return True
    except ValueError:
        return False


def _is_private_or_reserved(value: str) -> bool:
    address = ipaddress.ip_address(value)
    return address.is_private or address.is_loopback or address.is_link_local or address.is_reserved or address.is_unspecified or address.is_multicast
