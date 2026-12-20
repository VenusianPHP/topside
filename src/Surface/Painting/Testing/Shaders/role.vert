#version 450

/*
 * The vertex stage every role shares: a position in pixels becomes a clip position, and the point in
 * user space is taken through the paint matrix.
 */

layout(std140, set = 0, binding = 0) uniform Paint {
    vec4 viewport;
    vec4 paint_x;
    vec4 paint_y;
    vec4 color;
    vec4 points;
    vec4 params;
    uvec4 counts;
    vec4 stop_colors[16];
    vec4 stop_offsets[4];
} paint;

layout(location = 0) in vec2 position;
layout(location = 1) in vec2 coord;

layout(location = 0) out vec2 v_paint;

void main() {
    vec3 point = vec3(coord, 1.0);

    v_paint = vec2(dot(paint.paint_x.xyz, point), dot(paint.paint_y.xyz, point));
    gl_Position = vec4(position * paint.viewport.xy + paint.viewport.zw, 0.0, 1.0);
}
