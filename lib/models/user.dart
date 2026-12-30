class UserModel {
  final int id;
  final String fullName;
  final String email;
  final String role;
  final List<String> roles;

  const UserModel({
    required this.id,
    required this.fullName,
    required this.email,
    required this.role,
    required this.roles,
  });

  factory UserModel.fromJson(Map<String, dynamic> json) {
    const roleOrder = ['student', 'tutor', 'admin'];
    final assignedRoles = <String>{'student'};
    if (json['roles'] is List) {
      assignedRoles.addAll(
        (json['roles'] as List).map((role) => role.toString()),
      );
    } else if (json['role'] != null) {
      assignedRoles.add(json['role'].toString());
    }
    final roles = roleOrder.where(assignedRoles.contains).toList();

    return UserModel(
      id: int.tryParse(json['id'].toString()) ?? 0,
      fullName: json['full_name']?.toString() ?? '',
      email: json['email']?.toString() ?? '',
      role: roles.last,
      roles: roles,
    );
  }
}
