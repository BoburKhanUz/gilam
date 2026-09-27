/// The backend's password rule (8–72 characters with letters and digits),
/// checked early for a friendlier message; the server validates again.
final passwordShape = RegExp(r'^(?=.*[A-Za-z])(?=.*\d).{8,72}$');
