/** Upload limits, mirroring backend config/institute.php (sizes in kilobytes). The server checks them again. */
export const UPLOAD_LIMITS = {
  materials: { maxKb: 51200, extensions: ['pdf', 'mp4', 'webm', 'pptx', 'docx', 'xlsx', 'zip', 'jpg', 'png'] },
  homework: { maxKb: 15360, extensions: ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip', 'jpg', 'jpeg', 'png', 'webp', 'txt', 'mp3', 'm4a'] },
  logo: { maxKb: 2048, extensions: ['jpg', 'png', 'webp'] },
} as const;

/** The most files one homework, submission, exam paper or exam attempt carries. */
export const MAX_FILES = 10;

/** The extensions a material type accepts: a PDF, a video, or any allowed file. */
export function materialExtensions(type: 'pdf' | 'video' | 'file'): readonly string[] {
  if (type === 'pdf') return ['pdf'];
  if (type === 'video') return ['mp4', 'webm'];
  return UPLOAD_LIMITS.materials.extensions;
}
