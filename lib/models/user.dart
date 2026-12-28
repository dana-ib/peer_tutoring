class UserModel {
  final int id;
  final String fullName;
  final String email;
  final String role;

  const UserModel({
    required this.id,
    required this.fullName,
    required this.email,
    required this.role,
  });

  factory UserModel.fromJson(Map<String, dynamic> json) => UserModel(
    id: int.tryParse(json['id'].toString()) ?? 0,
    fullName: json['full_name']?.toString() ?? '',
    email: json['email']?.toString() ?? '',
    role: json['role']?.toString() ?? 'student',
  );
}
