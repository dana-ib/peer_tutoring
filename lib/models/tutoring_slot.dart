class TutoringSlot {
  final int id;
  final String tutorName;
  final String subject;
  final String date;
  final String startTime;
  final String endTime;
  final String room;
  final int remainingCapacity;
  final int roomCapacity;

  const TutoringSlot({
    required this.id,
    required this.tutorName,
    required this.subject,
    required this.date,
    required this.startTime,
    required this.endTime,
    required this.room,
    required this.remainingCapacity,
    required this.roomCapacity,
  });

  factory TutoringSlot.fromJson(Map<String, dynamic> json) => TutoringSlot(
    id: int.tryParse(json['id'].toString()) ?? 0,
    tutorName: json['tutor_name']?.toString() ?? '',
    subject: json['subject']?.toString() ?? '',
    date: json['slot_date']?.toString() ?? '',
    startTime: json['start_time']?.toString() ?? '',
    endTime: json['end_time']?.toString() ?? '',
    room: json['room_name']?.toString() ?? '',
    remainingCapacity: int.tryParse(json['remaining_capacity'].toString()) ?? 0,
    roomCapacity: int.tryParse(json['room_capacity'].toString()) ?? 0,
  );
}
